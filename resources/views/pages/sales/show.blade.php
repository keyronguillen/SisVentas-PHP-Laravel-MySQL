<?php

use App\Actions\Sales\CancelSale;
use App\Enums\Permission;
use App\Models\Sale;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Detalle de venta')] class extends Component {
    #[Locked]
    public Sale $sale;

    public function boot(): void
    {
        $this->authorize(Permission::ManageSales->value);
    }

    public function mount(Sale $sale): void
    {
        $this->sale = $sale;
    }

    public function cancel(CancelSale $cancel): void
    {
        $this->authorize(Permission::CancelSales->value);

        $cancel->handle(Auth::user(), $this->sale);

        Flux::toast(variant: 'success', text: 'Venta anulada. Sus unidades volvieron al stock.');
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header :title="'Venta n.º '.$sale->id" :subtitle="$sale->receiptLabel()">
        <div class="flex flex-wrap gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('sales.index')" wire:navigate>Ventas</flux:button>
            <flux:button icon="printer" :href="route('sales.receipt', $sale)" target="_blank">Comprobante</flux:button>
            <flux:button icon="document-text" :href="route('sales.pdf', $sale)" target="_blank">PDF</flux:button>
            @if (! $sale->isCancelled() && auth()->user()->can(Permission::CancelSales->value))
                <flux:button variant="danger" wire:click="cancel" wire:confirm="¿Anular esta venta? Sus unidades volverán al stock y no se puede deshacer.">Anular</flux:button>
            @endif
        </div>
    </x-page-header>

    @error('sale')
        <flux:callout variant="danger" icon="x-circle" :heading="$message" />
    @enderror

    <dl class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-5">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Cliente</dt>
            <dd class="font-medium">{{ $sale->customerName() }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Fecha</dt>
            <dd class="font-medium">{{ $sale->created_at->timezone(config('sisventas.timezone'))->format('d/m/Y H:i') }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Vendida por</dt>
            <dd class="font-medium">{{ $sale->user->name }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Forma de pago</dt>
            <dd class="font-medium">{{ $sale->paymentLabel() }}</dd>
            @if ($sale->payment_detail !== null)
                <dd class="break-words">{{ $sale->payment_detail }}</dd>
            @endif
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Estado</dt>
            <dd>
                <x-operation-badge :cancelled="$sale->isCancelled()" />
                @if ($sale->isCancelled())
                    <div class="mt-1">Por {{ $sale->canceller?->name }}, {{ $sale->cancelled_at->timezone(config('sisventas.timezone'))->format('d/m/Y H:i') }}</div>
                @endif
            </dd>
        </div>
    </dl>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Código</flux:table.column>
            <flux:table.column>Artículo</flux:table.column>
            <flux:table.column align="end">Cantidad</flux:table.column>
            <flux:table.column align="end">Precio</flux:table.column>
            <flux:table.column align="end">Descuento</flux:table.column>
            <flux:table.column align="end">Impuesto</flux:table.column>
            <flux:table.column align="end">Importe</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($sale->items()->with('product')->get() as $item)
                <flux:table.row :key="$item->id">
                    <flux:table.cell class="font-mono">{{ $item->product->code }}</flux:table.cell>
                    <flux:table.cell variant="strong">{{ $item->product->name }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $item->quantity }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::format($item->unit_price) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::format($item->discount) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::rate($item->tax_rate) }} %</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::format($item->total()) }}</flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <x-totals :subtotal="$sale->subtotal" :taxes="$sale->taxes()" :total="$sale->total" />
</section>
