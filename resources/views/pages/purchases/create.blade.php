<?php

use App\Actions\Purchases\RegisterPurchase;
use App\Enums\Permission;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Nueva compra')] class extends Component {
    public string $supplier_id = '';
    public string $receipt_type = '';
    public string $receipt_number = '';
    public string $purchased_on = '';
    public string $tax_rate = '';
    public string $productSearch = '';

    /** @var list<array{product_id: int, quantity: string, unit_cost: string}> */
    public array $items = [];

    public function boot(): void
    {
        $this->authorize(Permission::ManagePurchases->value);
    }

    public function mount(): void
    {
        $this->receipt_type = (string) array_key_first(config('sisventas.receipt_types'));
        $this->purchased_on = $this->today();
        $this->tax_rate = (string) config('sisventas.tax_rate');
    }

    /**
     * @return Collection<int, Supplier>
     */
    #[Computed]
    public function suppliers(): Collection
    {
        return Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function matches(): Collection
    {
        $term = trim($this->productSearch);

        if ($term === '') {
            return new Collection;
        }

        return Product::query()
            ->where('is_active', true)
            ->whereAny(['name', 'code'], 'like', '%'.addcslashes($term, '%_\\').'%')
            ->orderByRaw('code = ? desc', [$term])
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    /**
     * Artículos de las líneas, por id.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return Product::query()->findMany(array_column($this->items, 'product_id'))->keyBy('id');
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
            array_map(fn (array $item): array => ['quantity' => $this->quantity($item), 'price' => $this->amount($item['unit_cost'])], $this->items),
            $this->amount($this->tax_rate),
        );
    }

    public function lineTotal(int $index): string
    {
        return Money::line($this->quantity($this->items[$index]), $this->amount($this->items[$index]['unit_cost']));
    }

    /**
     * Intro en el buscador: añade el código exacto (lector) o el único resultado.
     */
    public function addFromSearch(): void
    {
        $term = trim($this->productSearch);
        $product = $this->matches->first(fn (Product $product): bool => strcasecmp($product->code, $term) === 0)
            ?? ($this->matches->count() === 1 ? $this->matches->first() : null);

        if ($product !== null) {
            $this->addProduct($product->id);
        }
    }

    public function addProduct(int $id): void
    {
        $product = Product::query()->where('is_active', true)->findOrFail($id);
        $index = array_search($product->id, array_column($this->items, 'product_id'), true);

        if ($index === false) {
            $this->items[] = ['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => ''];
        } else {
            $this->items[$index]['quantity'] = (string) ($this->quantity($this->items[$index]) + 1);
        }

        $this->productSearch = '';
        $this->resetValidation('items');
        unset($this->matches, $this->products, $this->totals);
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->resetValidation();
        unset($this->products, $this->totals);
    }

    public function save(RegisterPurchase $register): void
    {
        $this->receipt_number = trim($this->receipt_number);

        $validated = $this->validate([
            'supplier_id' => ['required', Rule::exists(Supplier::class, 'id')->where('is_active', true)],
            'receipt_type' => ['required', Rule::in(array_keys(config('sisventas.receipt_types')))],
            'receipt_number' => ['string', 'max:50'],
            'purchased_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()],
            'tax_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'items' => ['required', 'array', 'list', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists(Product::class, 'id')->where('is_active', true)],
            'items.*.quantity' => ['required', 'integer', 'between:1,100000'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999.99'],
        ], [
            'items.required' => 'Añade al menos un artículo.',
            'items.*.product_id.exists' => 'Este artículo ya no está activo. Quítalo para continuar.',
            'purchased_on.before_or_equal' => 'La fecha no puede ser futura.',
        ]);

        $purchase = $register->handle(
            Auth::user(),
            [
                'supplier_id' => (int) $validated['supplier_id'],
                'receipt_type' => $validated['receipt_type'],
                'receipt_number' => $validated['receipt_number'] === '' ? null : $validated['receipt_number'],
                'purchased_on' => $validated['purchased_on'],
                'tax_rate' => $validated['tax_rate'],
            ],
            array_map(fn (array $item): array => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'unit_cost' => (string) $item['unit_cost'],
            ], $validated['items']),
        );

        Flux::toast(variant: 'success', text: 'Compra registrada. El stock ya está actualizado.');
        $this->redirectRoute('purchases.show', $purchase, navigate: true);
    }

    private function today(): string
    {
        return now(config('sisventas.timezone'))->toDateString();
    }

    /**
     * @param  array{quantity: mixed}  $item
     */
    private function quantity(array $item): int
    {
        return (int) filter_var($item['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
    }

    private function amount(mixed $value): string
    {
        return is_scalar($value) && preg_match('/^\d{1,7}(\.\d{1,2})?$/', (string) $value) === 1 ? (string) $value : '0';
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Nueva compra" subtitle="Al guardarla, las unidades entran al stock" />

    @if ($this->suppliers->isEmpty())
        <flux:callout icon="information-circle">
            <flux:callout.text>
                Para registrar compras necesitas al menos un proveedor activo.
                <flux:callout.link :href="route('suppliers.index')" wire:navigate>Ir a Proveedores</flux:callout.link>
            </flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="save" class="space-y-6">
        <div class="grid items-start gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <flux:select wire:model="supplier_id" label="Proveedor" required>
                <flux:select.option value="">Elige un proveedor</flux:select.option>
                @foreach ($this->suppliers as $supplier)
                    <flux:select.option :value="$supplier->id">{{ $supplier->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="receipt_type" label="Tipo de comprobante" required>
                @foreach (config('sisventas.receipt_types') as $key => $label)
                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="receipt_number" label="Número de comprobante" maxlength="50" autocomplete="off" />
            <flux:input wire:model="purchased_on" label="Fecha" type="date" required />
            <flux:input wire:model.live.debounce.400ms="tax_rate" label="Impuesto (%)" type="number" min="0" max="100" step="0.01" required />
        </div>

        <flux:separator />

        <div class="relative max-w-lg">
            <flux:input
                wire:model.live.debounce.250ms="productSearch"
                wire:keydown.enter.prevent="addFromSearch"
                label="Añadir artículo"
                placeholder="Lee el código de barras o busca por nombre"
                icon="magnifying-glass"
                autocomplete="off"
            />

            @if (trim($productSearch) !== '')
                <div class="absolute z-10 mt-1 w-full rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-600 dark:bg-zinc-700">
                    @forelse ($this->matches as $match)
                        <button
                            type="button"
                            wire:key="match-{{ $match->id }}"
                            wire:click="addProduct({{ $match->id }})"
                            class="flex w-full justify-between gap-4 rounded-md px-3 py-2 text-start text-sm hover:bg-zinc-100 focus-visible:bg-zinc-100 dark:hover:bg-zinc-600 dark:focus-visible:bg-zinc-600"
                        >
                            <span>{{ $match->name }}</span>
                            <span class="font-mono text-zinc-500 dark:text-zinc-400">{{ $match->code }}</span>
                        </button>
                    @empty
                        <p class="px-3 py-2 text-sm">Ningún artículo activo coincide.</p>
                    @endforelse
                </div>
            @endif
        </div>

        <flux:error name="items" />

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Artículo</flux:table.column>
                <flux:table.column>Cantidad</flux:table.column>
                <flux:table.column>Costo unitario</flux:table.column>
                <flux:table.column align="end">Importe</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">Quitar</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($items as $index => $item)
                    @php($product = $this->products->get($item['product_id']))
                    <flux:table.row :key="'item-'.$item['product_id']">
                        <flux:table.cell variant="strong">
                            {{ $product?->name }}
                            <div class="font-mono text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $product?->code }}</div>
                            <flux:error :name="'items.'.$index.'.product_id'" />
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:input wire:model.live.debounce.400ms="items.{{ $index }}.quantity" type="number" min="1" max="100000" step="1" size="sm" class="min-w-24" :aria-label="'Cantidad de '.$product?->name" required />
                            <flux:error :name="'items.'.$index.'.quantity'" />
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:input wire:model.live.debounce.400ms="items.{{ $index }}.unit_cost" type="number" min="0" step="0.01" size="sm" class="min-w-28" :aria-label="'Costo unitario de '.$product?->name" required />
                            <flux:error :name="'items.'.$index.'.unit_cost'" />
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ Money::format($this->lineTotal($index)) }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeItem({{ $index }})" :aria-label="'Quitar '.$product?->name" />
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="text-center">Añade los artículos que compraste.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <x-totals :subtotal="$this->totals['subtotal']" :tax-rate="$tax_rate" :tax="$this->totals['tax']" :total="$this->totals['total']" />

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('purchases.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Registrar compra</flux:button>
        </div>
    </form>
</section>
