<?php

use App\Actions\Purchases\RegisterPurchase;
use App\Concerns\SelectsProducts;
use App\Enums\Permission;
use App\Models\CashSession;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\Fiscal;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Nueva compra')] class extends Component {
    use SelectsProducts;

    public string $supplier_id = '';
    public string $receipt_type = '';
    public string $receipt_number = '';
    public string $purchased_on = '';
    public string $tax_rate = '';

    public string $condition = 'cash';
    public string $due_on = '';

    /** Pago al contado o, a crédito, anticipo. */
    public string $method = '';
    public string $detail = '';
    public string $amount = '';
    public bool $from_cash = false;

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
        $this->method = (string) array_key_first(Fiscal::paymentMethods());
    }

    public function updatedCondition(): void
    {
        $this->reset('amount', 'from_cash');
        $this->resetValidation();

        if ($this->condition === 'credit' && $this->due_on === '') {
            $date = CarbonImmutable::canBeCreatedFromFormat($this->purchased_on, 'Y-m-d') ? $this->purchased_on : $this->today();
            $this->due_on = CarbonImmutable::parse($date)->addDays(config()->integer('sisventas.credit_days'))->toDateString();
        }
    }

    public function updatedMethod(): void
    {
        $this->from_cash = false;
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

    public function save(RegisterPurchase $register): void
    {
        $this->receipt_number = trim($this->receipt_number);
        $this->detail = trim($this->detail);
        $isCredit = $this->condition === 'credit';

        $validated = $this->validate([
            'supplier_id' => ['required', Rule::exists(Supplier::class, 'id')->where('is_active', true)],
            'receipt_type' => ['required', Rule::in(array_keys(config('sisventas.receipt_types')))],
            'receipt_number' => ['string', 'max:50'],
            'purchased_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()],
            'tax_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'condition' => ['required', Rule::in(['cash', 'credit'])],
            'due_on' => $isCredit ? ['required', 'date_format:Y-m-d', 'after_or_equal:purchased_on', 'before:'.CarbonImmutable::parse($this->today())->addYears(5)->toDateString()] : [],
            'method' => ['required', Rule::in(array_keys(Fiscal::paymentMethods()))],
            'detail' => [Rule::requiredIf($this->method === 'other' && (! $isCredit || $this->amount !== '')), 'string', 'max:100'],
            'amount' => $isCredit ? ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,9999999999999.99'] : [],
            'from_cash' => ['boolean'],
            'items' => ['required', 'array', 'list', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists(Product::class, 'id')->where('is_active', true)],
            'items.*.quantity' => ['required', 'integer', 'between:1,100000'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
        ], [
            'items.required' => 'Añade al menos un artículo.',
            'items.*.product_id.exists' => 'Este artículo ya no está activo. Quítalo para continuar.',
            'purchased_on.before_or_equal' => 'La fecha no puede ser futura.',
            'due_on.after_or_equal' => 'La fecha límite no puede ser anterior a la compra.',
            'detail.required' => 'Escribe cómo se pagó.',
        ]);

        $hasPayment = ! $isCredit || $this->amount !== '';
        $fromCash = $hasPayment && $this->from_cash && $this->method === CashSession::CASH;

        if ($fromCash) {
            $this->authorize(Permission::ManageSales->value);
        }

        /** @var numeric-string|null $amount */
        $amount = $isCredit ? $this->amount : null;

        $purchase = $register->handle(
            Auth::user(),
            [
                'supplier_id' => (int) $validated['supplier_id'],
                'receipt_type' => $validated['receipt_type'],
                'receipt_number' => $validated['receipt_number'] === '' ? null : $validated['receipt_number'],
                'purchased_on' => $validated['purchased_on'],
                'tax_rate' => $validated['tax_rate'],
                'due_on' => $isCredit ? $this->due_on : null,
                'payment' => $hasPayment ? [
                    'method' => $this->method,
                    'detail' => $this->detail === '' ? null : $this->detail,
                    'amount' => $amount,
                    'from_cash' => $fromCash,
                ] : null,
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

    protected function newLine(Product $product): array
    {
        return ['unit_cost' => ''];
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
            <flux:select wire:model.live="condition" label="Condición" required>
                <flux:select.option value="cash">Contado</flux:select.option>
                <flux:select.option value="credit">Crédito</flux:select.option>
            </flux:select>
            @if ($condition === 'credit')
                <flux:input wire:model="due_on" type="date" label="Fecha límite de pago" required />
            @endif
        </div>

        <flux:separator />

        <x-product-search :search="$productSearch" :matches="$this->matches" />

        <flux:error name="items" :nested="false" />

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Artículo</flux:table.column>
                <flux:table.column>Cantidad</flux:table.column>
                <flux:table.column>Costo unitario</flux:table.column>
                <flux:table.column align="end">Importe</flux:table.column>
                <flux:table.column align="end" aria-label="Quitar" />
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
                                    <div class="font-mono text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $product?->code }}</div>
                                </div>
                            </div>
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

        <x-totals :subtotal="$this->totals['subtotal']" :taxes="[['rate' => $tax_rate, 'tax' => $this->totals['tax']]]" :total="$this->totals['total']" />

        <div class="space-y-3">
            <flux:heading level="2">{{ $condition === 'credit' ? 'Anticipo (opcional)' : 'Pago' }}</flux:heading>
            <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <flux:select wire:model.live="method" label="Forma de pago" required>
                    @foreach (Fiscal::paymentMethods() as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="detail" label="Referencia" placeholder="Opcional, salvo con «Otro»" maxlength="100" autocomplete="off" />
                @if ($condition === 'credit')
                    <flux:input wire:model="amount" type="number" min="0.01" step="0.01" label="Importe del anticipo" placeholder="Sin anticipo" />
                @else
                    <flux:error name="amount" />
                @endif
            </div>
            <x-from-cash :$method label="Sale de la caja" />
        </div>

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('purchases.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Registrar compra</flux:button>
        </div>
    </form>
</section>
