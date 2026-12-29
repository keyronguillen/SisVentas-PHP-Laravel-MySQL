<?php

use App\Concerns\SearchesRecords;
use App\Enums\Permission;
use App\Models\Purchase;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Por pagar')] class extends Component {
    use SearchesRecords;

    #[Url(as: 'ver', except: 'pending')]
    public string $status = 'pending';

    public function boot(): void
    {
        $this->authorize(Permission::ManagePurchases->value);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Purchase>
     */
    #[Computed]
    public function purchases(): LengthAwarePaginator
    {
        return $this->filtered($this->status)
            ->with('supplier')
            // Primero lo que antes vence; sin fecha límite, lo más antiguo.
            ->orderByRaw('coalesce(due_on, purchased_on)')
            ->orderBy('id')
            ->paginate(10);
    }

    /**
     * Total e número de compras de cada estado, según la búsqueda.
     *
     * @return array<string, array{total: string, count: int}>
     */
    #[Computed]
    public function summary(): array
    {
        $summary = [];

        foreach (['pending', 'overdue', 'refund'] as $status) {
            $row = $this->filtered($status)->toBase()->selectRaw('count(*) as purchases, sum('.Purchase::DUE.') as due')->first();
            $summary[$status] = ['total' => number_format(abs((float) ($row->due ?? 0)), 2, '.', ''), 'count' => (int) ($row->purchases ?? 0)];
        }

        return $summary;
    }

    /**
     * @return Builder<Purchase>
     */
    private function filtered(string $status): Builder
    {
        $term = trim($this->search);
        $query = Purchase::query()->when($term !== '', fn (Builder $query) => $query->where(
            fn (Builder $query) => $query
                ->whereRelation('supplier', 'name', 'like', $this->searchPattern())
                ->orWhere('receipt_number', 'like', $this->searchPattern()),
        ));

        return match ($status) {
            'overdue' => $query->whereRaw(Purchase::DUE.' > 0')->whereDate('due_on', '<', CarbonImmutable::now(config()->string('sisventas.timezone'))->toDateString()),
            'refund' => $query->whereRaw(Purchase::DUE.' < 0'),
            default => $query->whereRaw(Purchase::DUE.' > 0'),
        };
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Por pagar" subtitle="Compras con saldo pendiente. Entra en cada una para registrar un pago" />

    <div class="grid gap-4 sm:grid-cols-3">
        @foreach (['pending' => 'Por pagar', 'overdue' => 'Vencido', 'refund' => 'Por recuperar'] as $key => $label)
            <x-stat-tile :label="$label" :value="Money::format($this->summary[$key]['total'])">
                {{ $this->summary[$key]['count'] }} {{ $this->summary[$key]['count'] === 1 ? 'compra' : 'compras' }}
            </x-stat-tile>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-4">
        <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" placeholder="Buscar por proveedor o comprobante" aria-label="Buscar compras pendientes" class="max-w-sm" />
        <flux:select wire:model.live="status" aria-label="Estado" class="max-w-48">
            <flux:select.option value="pending">Pendientes</flux:select.option>
            <flux:select.option value="overdue">Vencidas</flux:select.option>
            <flux:select.option value="refund">Por recuperar</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->purchases">
        <flux:table.columns>
            <flux:table.column>Compra</flux:table.column>
            <flux:table.column>Proveedor</flux:table.column>
            <flux:table.column>Vence</flux:table.column>
            <flux:table.column align="end">Pagado</flux:table.column>
            <flux:table.column align="end">Saldo</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->purchases as $purchase)
                <flux:table.row :key="$purchase->id">
                    <flux:table.cell>
                        {{ $purchase->receiptLabel() }}
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $purchase->purchased_on->format('d/m/Y') }}</div>
                    </flux:table.cell>
                    <flux:table.cell variant="strong">{{ $purchase->supplier->name }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $purchase->due_on?->format('d/m/Y') ?? '—' }}
                        @if ($purchase->isOverdue())
                            <div><flux:badge size="sm" color="red">Vencida</flux:badge></div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ Money::format($purchase->paid) }}</flux:table.cell>
                    <flux:table.cell align="end" variant="strong">{{ Money::format(ltrim($purchase->due(), '-')) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" :href="route('purchases.show', $purchase)" wire:navigate>{{ (float) $purchase->due() > 0 ? 'Pagar' : 'Recuperar' }}</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center">{{ $search === '' ? 'Nada pendiente.' : 'Ninguna compra coincide con la búsqueda.' }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
