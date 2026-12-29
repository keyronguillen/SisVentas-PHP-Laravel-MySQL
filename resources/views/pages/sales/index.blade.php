<?php

use App\Concerns\SearchesRecords;
use App\Enums\Permission;
use App\Models\Sale;
use App\Support\Money;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Ventas')] class extends Component {
    use SearchesRecords;

    public function boot(): void
    {
        $this->authorize(Permission::ManageSales->value);
    }

    /**
     * @return LengthAwarePaginator<int, Sale>
     */
    #[Computed]
    public function sales(): LengthAwarePaginator
    {
        $term = trim($this->search);
        // También el número del comprobante o de una nota, por ejemplo 001-00001-0000000012.
        $receipt = preg_match('/^(\d{1,3})-(\d{1,5})-(\d{1,10})$/', $term, $parts) === 1
            ? ['branch' => (int) $parts[1], 'terminal' => (int) $parts[2], 'number' => (int) $parts[3]]
            : null;

        return Sale::query()
            ->with('customer')
            ->when($term !== '', fn ($query) => $query->where(
                fn ($query) => $query
                    ->whereRelation('customer', 'name', 'like', $this->searchPattern())
                    ->when(ctype_digit($term), fn ($query) => $query->orWhere('id', $term))
                    ->when($receipt, fn ($query, array $receipt) => $query->orWhereHas('documents', fn ($query) => $query->where($receipt))),
            ))
            ->orderByDesc('id')
            ->paginate(10);
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Ventas" subtitle="Mercancía que sale del almacén">
        <flux:button variant="primary" icon="plus" :href="route('sales.create')" wire:navigate>Nueva venta</flux:button>
    </x-page-header>

    <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" placeholder="Buscar por número o cliente" aria-label="Buscar ventas" class="max-w-sm" />

    <flux:table :paginate="$this->sales">
        <flux:table.columns>
            <flux:table.column>N.º</flux:table.column>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Cliente</flux:table.column>
            <flux:table.column align="end">Total</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->sales as $sale)
                <flux:table.row :key="$sale->id">
                    <flux:table.cell>{{ $sale->id }}</flux:table.cell>
                    <flux:table.cell>{{ $sale->created_at->timezone(config('sisventas.timezone'))->format('d/m/Y H:i') }}</flux:table.cell>
                    <flux:table.cell variant="strong">{{ $sale->customerName() }}</flux:table.cell>
                    <flux:table.cell align="end">
                        {{ Money::format($sale->total) }}
                        @if ($sale->isAdjusted() && ! $sale->isCancelled())
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">Con notas: {{ Money::format($sale->balance()) }}</div>
                        @endif
                        @if ((float) $sale->due() !== 0.0)
                            <div class="text-xs {{ $sale->isOverdue() ? 'font-medium text-red-700 dark:text-red-400' : 'text-zinc-500 dark:text-zinc-400' }}">{{ (float) $sale->due() > 0 ? 'Debe' : 'Por devolver' }}: {{ Money::format(ltrim($sale->due(), '-')) }}</div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell><x-operation-badge :cancelled="$sale->isCancelled()" :adjusted="$sale->isAdjusted()" /></flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" :href="route('sales.show', $sale)" wire:navigate>Ver</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center">
                        {{ $search === '' ? 'Todavía no hay ventas.' : 'Ninguna venta coincide con la búsqueda.' }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
