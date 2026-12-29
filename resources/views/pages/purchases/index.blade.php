<?php

use App\Concerns\SearchesRecords;
use App\Enums\Permission;
use App\Models\Purchase;
use App\Support\Money;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Compras')] class extends Component {
    use SearchesRecords;

    public function boot(): void
    {
        $this->authorize(Permission::ManagePurchases->value);
    }

    /**
     * @return LengthAwarePaginator<int, Purchase>
     */
    #[Computed]
    public function purchases(): LengthAwarePaginator
    {
        return Purchase::query()
            ->with('supplier')
            ->when(trim($this->search) !== '', fn ($query) => $query->where(
                fn ($query) => $query
                    ->where('receipt_number', 'like', $this->searchPattern())
                    ->orWhereRelation('supplier', 'name', 'like', $this->searchPattern()),
            ))
            ->orderByDesc('purchased_on')
            ->orderByDesc('id')
            ->paginate(10);
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Compras" subtitle="Mercancía que entra al almacén">
        <flux:button variant="primary" icon="plus" :href="route('purchases.create')" wire:navigate>Nueva compra</flux:button>
    </x-page-header>

    <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" placeholder="Buscar por proveedor o comprobante" aria-label="Buscar compras" class="max-w-sm" />

    <flux:table :paginate="$this->purchases">
        <flux:table.columns>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Proveedor</flux:table.column>
            <flux:table.column>Comprobante</flux:table.column>
            <flux:table.column align="end">Total</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->purchases as $purchase)
                <flux:table.row :key="$purchase->id">
                    <flux:table.cell>{{ $purchase->purchased_on->format('d/m/Y') }}</flux:table.cell>
                    <flux:table.cell variant="strong">{{ $purchase->supplier->name }}</flux:table.cell>
                    <flux:table.cell>{{ $purchase->receiptLabel() }}</flux:table.cell>
                    <flux:table.cell align="end">
                        {{ Money::format($purchase->total) }}
                        @if ((float) $purchase->due() !== 0.0)
                            <div class="text-xs {{ $purchase->isOverdue() ? 'font-medium text-red-700 dark:text-red-400' : 'text-zinc-500 dark:text-zinc-400' }}">{{ (float) $purchase->due() > 0 ? 'Debes' : 'A favor' }}: {{ Money::format(ltrim($purchase->due(), '-')) }}</div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell><x-operation-badge :cancelled="$purchase->isCancelled()" /></flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" :href="route('purchases.show', $purchase)" wire:navigate>Ver</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center">
                        {{ $search === '' ? 'Todavía no hay compras.' : 'Ninguna compra coincide con la búsqueda.' }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
