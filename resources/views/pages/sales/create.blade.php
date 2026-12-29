<?php

use App\Actions\Sales\RegisterSale;
use App\Concerns\SelectsProducts;
use App\Enums\Permission;
use App\Models\Customer;
use App\Models\Product;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Nueva venta')] class extends Component {
    use SelectsProducts;

    public string $customer_id = '';
    public string $receipt_type = '';

    /** Impuesto con el que se calculó el total que ve el vendedor. */
    #[Locked]
    public string $tax_rate = '';

    /** @var list<array{product_id: int, quantity: string, unit_price: string, discount: string}> */
    public array $items = [];

    public function boot(): void
    {
        $this->authorize(Permission::ManageSales->value);
    }

    public function mount(): void
    {
        $this->receipt_type = (string) array_key_first(config('sisventas.receipt_types'));
        $this->tax_rate = (string) config('sisventas.tax_rate');
    }

    /**
     * @return Collection<int, Customer>
     */
    #[Computed]
    public function customers(): Collection
    {
        return Customer::query()->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * Totales provisionales: las líneas incompletas cuentan como cero.
     *
     * @return array{subtotal: string, tax: string, total: string}
     */
    #[Computed]
    public function totals(): array
    {
        return Money::totals(
            array_map(fn (array $item): array => [
                'quantity' => $this->quantity($item),
                'price' => $this->amount($item['unit_price']),
                'discount' => $this->amount($item['discount']),
            ], $this->items),
            $this->tax_rate,
        );
    }

    public function lineTotal(int $index): string
    {
        $item = $this->items[$index];

        return Money::line($this->quantity($item), $this->amount($item['unit_price']), $this->amount($item['discount']));
    }

    public function save(RegisterSale $register): void
    {
        $validated = $this->validate([
            'customer_id' => ['nullable', Rule::exists(Customer::class, 'id')->where('is_active', true)],
            'receipt_type' => ['required', Rule::in(array_keys(config('sisventas.receipt_types')))],
            'items' => ['required', 'array', 'list', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists(Product::class, 'id')],
            'items.*.quantity' => ['required', 'integer', 'between:1,100000'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'items.*.discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
        ], ['items.required' => 'Añade al menos un artículo.']);

        if (bccomp($this->tax_rate, (string) config('sisventas.tax_rate'), 2) !== 0) {
            $this->tax_rate = (string) config('sisventas.tax_rate');
            unset($this->totals);

            throw ValidationException::withMessages(['items' => 'El impuesto cambió. Revisa el nuevo total y vuelve a registrar.']);
        }

        try {
            $sale = $register->handle(
                Auth::user(),
                [
                    'customer_id' => $this->customer_id === '' ? null : (int) $this->customer_id,
                    'receipt_type' => $validated['receipt_type'],
                ],
                array_map(fn (array $item): array => [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (string) $item['unit_price'],
                    'discount' => ($item['discount'] ?? '') === '' ? '0' : (string) $item['discount'],
                ], $validated['items']),
            );
        } catch (ValidationException $exception) {
            $this->refreshPrices();

            throw $exception;
        }

        Flux::toast(variant: 'success', text: 'Venta registrada.');
        $this->redirectRoute('sales.show', $sale, navigate: true);
    }

    /**
     * El precio siempre sale del artículo; el vendedor solo puede aplicar un descuento.
     *
     * @return array{unit_price: string, discount: string}
     */
    protected function newLine(Product $product): array
    {
        return ['unit_price' => $product->price, 'discount' => ''];
    }

    private function refreshPrices(): void
    {
        unset($this->products, $this->totals);

        foreach ($this->items as $index => $item) {
            $this->items[$index]['unit_price'] = $this->products->get($item['product_id'])->price ?? $item['unit_price'];
        }
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Nueva venta" subtitle="Al guardarla, las unidades salen del stock" />

    <form wire:submit="save" class="space-y-6">
        <div class="grid items-start gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <flux:select wire:model="customer_id" label="Cliente">
                <flux:select.option value="">Cliente general</flux:select.option>
                @foreach ($this->customers as $customer)
                    <flux:select.option :value="$customer->id">{{ $customer->name }}{{ $customer->document_number === null ? '' : ' ('.$customer->document_number.')' }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="receipt_type" label="Tipo de comprobante" required>
                @foreach (config('sisventas.receipt_types') as $key => $label)
                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <flux:separator />

        <x-product-search :search="$productSearch" :matches="$this->matches" for-sale />

        <flux:error name="items" :nested="false" />

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Artículo</flux:table.column>
                <flux:table.column>Cantidad</flux:table.column>
                <flux:table.column align="end">Precio</flux:table.column>
                <flux:table.column>Descuento</flux:table.column>
                <flux:table.column align="end">Importe</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">Quitar</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($items as $index => $item)
                    @php($product = $this->products->get($item['product_id']))
                    <flux:table.row :key="'item-'.$item['product_id']">
                        <flux:table.cell variant="strong">
                            <div class="flex items-center gap-3">
                                <x-product-photo :product="$product" />
                                <div>
                                    {{ $product?->name }}
                                    <div class="text-xs font-normal text-zinc-500 dark:text-zinc-400">Stock: {{ $product?->stock }}</div>
                                </div>
                            </div>
                            <flux:error :name="'items.'.$index.'.product_id'" />
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:input wire:model.live.debounce.400ms="items.{{ $index }}.quantity" type="number" min="1" max="100000" step="1" size="sm" class="min-w-20" :aria-label="'Cantidad de '.$product?->name" required />
                            <flux:error :name="'items.'.$index.'.quantity'" />
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            {{ Money::format($this->amount($item['unit_price'])) }}
                            <flux:error :name="'items.'.$index.'.unit_price'" class="whitespace-normal" />
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:input wire:model.live.debounce.400ms="items.{{ $index }}.discount" type="number" min="0" step="0.01" size="sm" class="min-w-24" placeholder="0" :aria-label="'Descuento de '.$product?->name" />
                            <flux:error :name="'items.'.$index.'.discount'" />
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ Money::format($this->lineTotal($index)) }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeItem({{ $index }})" :aria-label="'Quitar '.$product?->name" />
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6" class="text-center">Añade los artículos que vas a vender.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <x-totals :subtotal="$this->totals['subtotal']" :tax-rate="$tax_rate" :tax="$this->totals['tax']" :total="$this->totals['total']" />

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('sales.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Registrar venta</flux:button>
        </div>
    </form>
</section>
