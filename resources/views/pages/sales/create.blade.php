<?php

use App\Actions\Sales\RegisterSale;
use App\Concerns\SelectsProducts;
use App\Enums\Permission;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Support\Fiscal;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Nueva venta')] class extends Component {
    use SelectsProducts;

    /** La factura electrónica de Costa Rica admite hasta cuatro. */
    public const MAX_PAYMENTS = 4;

    public string $customer_id = '';
    public string $receipt_type = '';

    public string $condition = 'cash';
    public string $due_on = '';

    /** @var list<array{method: string, detail: string, amount: string, received: string}> */
    public array $payments = [];

    /** @var list<array{product_id: int, quantity: string, unit_price: string, discount: string, tax_rate: string}> */
    public array $items = [];

    public function boot(): void
    {
        $this->authorize(Permission::ManageSales->value);
    }

    public function mount(): void
    {
        $this->receipt_type = (string) array_key_first(config('sisventas.receipt_types'));
        $this->due_on = $this->today()->addDays(config()->integer('sisventas.credit_days'))->toDateString();
        $this->addPayment();
    }

    /**
     * Al contado se empieza con un pago por el total; a crédito, sin ninguno.
     */
    public function updatedCondition(): void
    {
        $this->payments = [];
        $this->resetValidation();

        if ($this->condition !== 'credit') {
            $this->addPayment();
        }
    }

    /**
     * El efectivo recibido solo se pide en efectivo: al cambiar de forma de pago no debe quedar oculto.
     */
    public function updatedPayments(mixed $value, ?string $key = null): void
    {
        if ($key !== null && str_ends_with($key, '.method') && $value !== CashSession::CASH) {
            $this->payments[(int) $key]['received'] = '';
            $this->resetValidation('payments.'.(int) $key.'.received');
        }
    }

    /**
     * Lo que cubre ese pago: su importe o, si va vacío, lo que falta.
     */
    public function covered(int $index): string
    {
        $amount = $this->payments[$index]['amount'] ?? '';

        return $amount === '' && $this->condition !== 'credit' ? $this->missing : $amount;
    }

    public function addPayment(): void
    {
        if (count($this->payments) < self::MAX_PAYMENTS) {
            $this->payments[] = ['method' => (string) array_key_first(Fiscal::paymentMethods()), 'detail' => '', 'amount' => '', 'received' => ''];
        }
    }

    public function removePayment(int $index): void
    {
        unset($this->payments[$index]);
        $this->payments = array_values($this->payments);
        $this->resetValidation();
    }

    /**
     * Lo que falta por repartir entre los pagos; negativo si se pasan.
     *
     * @return numeric-string
     */
    #[Computed]
    public function missing(): string
    {
        $missing = $this->totals['total'];

        foreach ($this->payments as $payment) {
            $missing = bcsub($missing, $this->paymentAmount($payment['amount'] ?? ''), 2);
        }

        return $missing;
    }

    /**
     * @return numeric-string
     */
    private function paymentAmount(mixed $value): string
    {
        return is_string($value) && is_numeric($value) && preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) === 1 ? $value : '0';
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config()->string('sisventas.timezone'))->startOfDay();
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
     * @return array{subtotal: string, tax: string, total: string, taxes: list<array{rate: string, tax: string}>}
     */
    #[Computed]
    public function totals(): array
    {
        return Money::sum(array_map(function (array $item, int $index): array {
            $base = $this->lineTotal($index);
            $rate = $this->amount($item['tax_rate']);

            return ['base' => $base, 'tax_rate' => $rate, 'tax' => Money::tax($base, $rate)];
        }, $this->items, array_keys($this->items)));
    }

    public function lineTotal(int $index): string
    {
        $item = $this->items[$index];

        return Money::line($this->quantity($item), $this->amount($item['unit_price']), $this->amount($item['discount']));
    }

    public function save(RegisterSale $register): void
    {
        $isCredit = $this->condition === 'credit';
        $this->payments = array_map(fn (array $payment): array => [...$payment, 'detail' => trim((string) ($payment['detail'] ?? ''))], $this->payments);

        $validated = $this->validate([
            'customer_id' => ['nullable', Rule::exists(Customer::class, 'id')->where('is_active', true)],
            'receipt_type' => ['required', Rule::in(array_keys(config('sisventas.receipt_types')))],
            'condition' => ['required', Rule::in(['cash', 'credit'])],
            'due_on' => $isCredit ? ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()->toDateString(), 'before:'.$this->today()->addYears(5)->toDateString()] : [],
            'payments' => [$isCredit ? 'present' : 'required', 'array', 'list', 'max:'.self::MAX_PAYMENTS],
            'payments.*.method' => ['required', Rule::in(array_keys(Fiscal::paymentMethods()))],
            'payments.*.detail' => ['required_if:payments.*.method,other', 'string', 'max:100'],
            'payments.*.amount' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,9999999999999.99'],
            'payments.*.received' => ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,9999999999999.99'],
            'items' => ['required', 'array', 'list', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists(Product::class, 'id')],
            'items.*.quantity' => ['required', 'integer', 'between:1,100000'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'items.*.discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'items.*.tax_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], [
            'items.required' => 'Añade al menos un artículo.',
            'payments.required' => 'Añade al menos un pago, o elige venta a crédito.',
            'payments.*.detail.required_if' => 'Escribe cómo pagó.',
            'due_on.after_or_equal' => 'La fecha límite no puede ser anterior a hoy.',
        ]);

        try {
            $sale = $register->handle(
                Auth::user(),
                [
                    'customer_id' => $this->customer_id === '' ? null : (int) $this->customer_id,
                    'receipt_type' => $validated['receipt_type'],
                    'due_on' => $isCredit ? $this->due_on : null,
                    'payments' => array_map(fn (array $payment): array => [
                        'method' => (string) $payment['method'],
                        'detail' => $payment['detail'] === '' ? null : $payment['detail'],
                        'amount' => ($payment['amount'] ?? '') === '' ? null : (string) $payment['amount'],
                        'received' => ($payment['received'] ?? '') === '' ? null : (string) $payment['received'],
                    ], $validated['payments']),
                ],
                array_map(fn (array $item): array => [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (string) $item['unit_price'],
                    'discount' => ($item['discount'] ?? '') === '' ? '0' : (string) $item['discount'],
                    'tax_rate' => (string) $item['tax_rate'],
                ], $validated['items']),
            );
        } catch (ValidationException $exception) {
            $this->refreshPrices();

            throw $exception;
        }

        // Es lo último que se mira antes de abrir el cajón.
        $change = $sale->payments()->get()->reduce(fn (string $sum, Payment $payment): string => bcadd($sum, $payment->change() ?? '0', 2), '0.00');
        Flux::toast(variant: 'success', text: bccomp($change, '0', 2) > 0 ? 'Venta registrada. Vuelto: '.Money::format($change) : 'Venta registrada.', duration: bccomp($change, '0', 2) > 0 ? 15000 : 5000);
        $this->redirectRoute('sales.show', $sale, navigate: true);
    }

    /**
     * El precio y el impuesto siempre salen del artículo; el vendedor solo puede aplicar un descuento.
     *
     * @return array{unit_price: string, discount: string, tax_rate: string}
     */
    protected function newLine(Product $product): array
    {
        return ['unit_price' => $product->price, 'discount' => '', 'tax_rate' => $product->effectiveTaxRate()];
    }

    private function refreshPrices(): void
    {
        unset($this->products, $this->totals);

        foreach ($this->items as $index => $item) {
            $product = $this->products->get($item['product_id']);

            if ($product !== null) {
                $this->items[$index]['unit_price'] = $product->price;
                $this->items[$index]['tax_rate'] = $product->effectiveTaxRate();
            }
        }
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Nueva venta" subtitle="Al guardarla, las unidades salen del stock" />

    <form wire:submit="save" class="space-y-6">
        <div class="grid items-start gap-6 sm:grid-cols-2 xl:grid-cols-4">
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
            <flux:select wire:model.live="condition" label="Condición" required>
                <flux:select.option value="cash">Contado</flux:select.option>
                <flux:select.option value="credit">Crédito</flux:select.option>
            </flux:select>
            @if ($condition === 'credit')
                <flux:input wire:model="due_on" type="date" label="Fecha límite de pago" required />
            @endif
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
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">+ {{ Money::rate($this->amount($item['tax_rate'])) }} %</div>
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

        <x-cash-closed-notice />

        <div class="grid items-start gap-6 xl:grid-cols-[2fr_1fr]">
            <div class="order-last min-w-0 space-y-3 xl:order-first">
                <flux:heading level="2">{{ $condition === 'credit' ? 'Anticipo' : 'Pago' }}</flux:heading>
                @foreach ($payments as $index => $payment)
                    <div wire:key="payment-{{ $index }}-{{ count($payments) }}" class="grid grid-cols-[1fr_auto] items-start gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
                        <div class="max-sm:col-span-2">
                            <flux:select wire:model.live="payments.{{ $index }}.method" aria-label="Forma de pago" required>
                                @foreach (Fiscal::paymentMethods() as $key => $label)
                                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:error :name="'payments.'.$index.'.method'" />
                        </div>
                        <div class="max-sm:col-span-2">
                            <flux:input wire:model="payments.{{ $index }}.detail" placeholder="Referencia" aria-label="Referencia del pago" maxlength="100" autocomplete="off" />
                            <flux:error :name="'payments.'.$index.'.detail'" />
                        </div>
                        <div>
                            <flux:input wire:model.live.debounce.400ms="payments.{{ $index }}.amount" type="number" min="0.01" step="0.01" :placeholder="$condition === 'credit' ? 'Importe' : ((float) $this->missing > 0 ? 'Resto: '.$this->missing : 'Resto')" aria-label="Importe del pago" />
                            <flux:error :name="'payments.'.$index.'.amount'" />
                        </div>
                        <flux:button variant="ghost" icon="x-mark" wire:click="removePayment({{ $index }})" aria-label="Quitar pago" />
                        @if ($payment['method'] === CashSession::CASH)
                            <div class="col-span-full flex flex-wrap items-center gap-x-4 gap-y-1">
                                <flux:input wire:model.live.debounce.300ms="payments.{{ $index }}.received" type="number" min="0.01" step="0.01" class="max-w-52" placeholder="Recibido (opcional)" aria-label="Efectivo recibido" />
                                <x-change-hint :amount="$this->covered($index)" :received="(string) ($payment['received'] ?? '')" />
                                <flux:error :name="'payments.'.$index.'.received'" />
                            </div>
                        @endif
                    </div>
                @endforeach
                <flux:error name="payments" :nested="false" />
                @if (count($payments) < $this::MAX_PAYMENTS)
                    <flux:button size="sm" icon="plus" wire:click="addPayment">{{ $condition === 'credit' ? 'Añadir anticipo' : 'Añadir otra forma de pago' }}</flux:button>
                @endif
                @if ($condition === 'credit')
                    <flux:text>Quedará por cobrar: <strong data-test="missing">{{ Money::format($this->missing) }}</strong></flux:text>
                @endif
            </div>
            <x-totals :subtotal="$this->totals['subtotal']" :taxes="$this->totals['taxes']" :total="$this->totals['total']" />
        </div>

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('sales.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Registrar venta</flux:button>
        </div>
    </form>
</section>
