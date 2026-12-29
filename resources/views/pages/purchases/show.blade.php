<?php

use App\Actions\Purchases\CancelPurchase;
use App\Enums\Permission;
use App\Models\Purchase;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Detalle de compra')] class extends Component {
    #[Locked]
    public Purchase $purchase;

    public function boot(): void
    {
        $this->authorize(Permission::ManagePurchases->value);
    }

    public function mount(Purchase $purchase): void
    {
        $this->purchase = $purchase;
    }

    public function cancel(CancelPurchase $cancel): void
    {
        $cancel->handle(Auth::user(), $this->purchase);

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

    <dl class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-4">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Proveedor</dt>
            <dd class="font-medium">{{ $purchase->supplier->name }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Fecha</dt>
            <dd class="font-medium">{{ $purchase->purchased_on->format('d/m/Y') }}</dd>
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
</section>
