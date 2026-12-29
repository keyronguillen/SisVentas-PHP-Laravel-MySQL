<?php

use App\Actions\Purchases\CancelPurchase;
use App\Actions\Purchases\CancelPurchasePayment;
use App\Actions\Purchases\RegisterPurchasePayment;
use App\Enums\Permission;
use App\Models\CashSession;
use App\Models\Purchase;
use App\Support\Fiscal;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Detalle de compra')] class extends Component {
    #[Locked]
    public Purchase $purchase;

    public string $method = '';
    public string $detail = '';
    public string $amount = '';
    public bool $from_cash = false;

    public function boot(): void
    {
        $this->authorize(Permission::ManagePurchases->value);
    }

    public function mount(Purchase $purchase): void
    {
        $this->purchase = $purchase;
        $this->suggestPayment();
    }

    /**
     * Propone pagar, o recuperar, todo lo que falta.
     */
    private function suggestPayment(): void
    {
        $this->reset('detail', 'from_cash');
        $this->method = (string) array_key_first(Fiscal::paymentMethods());
        $this->amount = ltrim($this->purchase->due(), '-');
    }

    public function updatedMethod(): void
    {
        $this->from_cash = false;
    }

    public function pay(RegisterPurchasePayment $register, bool $refund): void
    {
        $this->detail = trim($this->detail);
        $this->validate([
            'method' => ['required', Rule::in(array_keys(Fiscal::paymentMethods()))],
            'detail' => ['required_if:method,other', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,9999999999999.99'],
            'from_cash' => ['boolean'],
        ], ['detail.required_if' => 'Escribe cómo se pagó.']);

        $fromCash = $this->from_cash && $this->method === CashSession::CASH;

        if ($fromCash) {
            $this->authorize(Permission::ManageSales->value);
        }

        /** @var numeric-string $amount */
        $amount = $this->amount;

        try {
            $register->handle(Auth::user(), $this->purchase, $this->method, $this->detail === '' ? null : $this->detail, $amount, $refund, $fromCash);
        } catch (ValidationException $exception) {
            // Otra persona pudo pagar mientras tanto.
            $this->purchase->refresh();

            throw $exception;
        }

        $this->suggestPayment();
        Flux::toast(variant: 'success', text: $refund ? 'Devolución registrada.' : 'Pago registrado.');
    }

    public function cancelPayment(CancelPurchasePayment $cancel, int $id): void
    {
        $cancel->handle(Auth::user(), $this->purchase->payments()->findOrFail($id));

        $this->purchase->refresh();
        $this->suggestPayment();
        Flux::toast(variant: 'success', text: 'Pago anulado.');
    }

    public function cancel(CancelPurchase $cancel): void
    {
        $cancel->handle(Auth::user(), $this->purchase);
        $this->suggestPayment();

        Flux::toast(variant: 'success', text: 'Compra anulada. Sus unidades salieron del stock.');
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header :title="'Compra n.º '.$purchase->id" :subtitle="$purchase->receiptLabel()">
        <div class="flex gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('purchases.index')" wire:navigate>Compras</flux:button>
            @unless ($purchase->isCancelled())
                <flux:button variant="danger" wire:click="cancel" wire:confirm="¿Anular esta compra? Sus unidades saldrán del stock y no se puede deshacer.">Anular</flux:button>
            @endunless
        </div>
    </x-page-header>

    @error('purchase')
        <flux:callout variant="danger" icon="x-circle" :heading="$message" />
    @enderror

    <dl class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-5">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Proveedor</dt>
            <dd class="font-medium">{{ $purchase->supplier->name }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Fecha</dt>
            <dd class="font-medium">{{ $purchase->purchased_on->format('d/m/Y') }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Condición</dt>
            <dd class="font-medium">{{ $purchase->due_on === null ? 'Contado' : 'Crédito, vence el '.$purchase->due_on->format('d/m/Y') }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Registrada por</dt>
            <dd class="font-medium">{{ $purchase->user->name }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Estado</dt>
            <dd>
                <x-operation-badge :cancelled="$purchase->isCancelled()" />
                @if ($purchase->isCancelled())
                    <div class="mt-1">Por {{ $purchase->canceller?->name }}, {{ $purchase->cancelled_at->timezone(config('sisventas.timezone'))->format('d/m/Y H:i') }}</div>
                @endif
            </dd>
        </div>
    </dl>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Código</flux:table.column>
            <flux:table.column>Artículo</flux:table.column>
            <flux:table.column align="end">Cantidad</flux:table.column>
            <flux:table.column align="end">Costo unitario</flux:table.column>
            <flux:table.column align="end">Importe</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($purchase->items()->with('product')->get() as $item)
                <flux:table.row :key="$item->id">
                    <flux:table.cell class="font-mono">{{ $item->product->code }}</flux:table.cell>
                    <flux:table.cell variant="strong">{{ $item->product->name }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $item->quantity }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::format($item->unit_cost) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::format(Money::line($item->quantity, $item->unit_cost)) }}</flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <x-totals :subtotal="$purchase->subtotal" :taxes="[['rate' => $purchase->tax_rate, 'tax' => $purchase->tax]]" :total="$purchase->total" />

    <x-purchase-payments :$purchase :$method />
</section>
