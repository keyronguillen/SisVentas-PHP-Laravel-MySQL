<?php

use App\Concerns\SearchesRecords;
use App\Enums\Permission;
use App\Models\Sale;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Por cobrar')] class extends Component {
    use SearchesRecords;

    #[Url(as: 'ver', except: 'pending')]
    public string $status = 'pending';

    public function boot(): void
    {
        $this->authorize(Permission::ManageSales->value);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Sale>
     */
    #[Computed]
    public function sales(): LengthAwarePaginator
    {
        return $this->filtered($this->status)
            ->with('customer', 'documents')
            // Primero lo que antes vence; sin fecha límite, lo más antiguo.
            ->orderByRaw('coalesce(due_on, date(created_at))')
            ->orderBy('id')
            ->paginate(10);
    }

    /**
     * Total e importe de ventas de cada estado, según la búsqueda.
     *
     * @return array<string, array{total: string, count: int}>
     */
    #[Computed]
    public function summary(): array
    {
        $summary = [];

        foreach (['pending', 'overdue', 'refund'] as $status) {
            $row = $this->filtered($status)->toBase()->selectRaw('count(*) as sales, sum('.Sale::DUE.') as due')->first();
            $summary[$status] = ['total' => number_format(abs((float) ($row->due ?? 0)), 2, '.', ''), 'count' => (int) ($row->sales ?? 0)];
        }

        return $summary;
    }

    /**
     * @return Builder<Sale>
     */
    private function filtered(string $status): Builder
    {
        $term = trim($this->search);
        $query = Sale::query()->when($term !== '', fn (Builder $query) => $query->where(
            fn (Builder $query) => $query
                ->whereRelation('customer', 'name', 'like', $this->searchPattern())
                ->when(ctype_digit($term), fn (Builder $query) => $query->orWhere('id', $term)),
        ));

        return match ($status) {
            'overdue' => $query->whereRaw(Sale::DUE.' > 0')->whereDate('due_on', '<', CarbonImmutable::now(config()->string('sisventas.timezone'))->toDateString()),
            'refund' => $query->whereRaw(Sale::DUE.' < 0'),
            default => $query->whereRaw(Sale::DUE.' > 0'),
        };
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Por cobrar" subtitle="Ventas con saldo pendiente. Entra en cada una para registrar un abono" />

    <div class="grid gap-4 sm:grid-cols-3">
        @foreach (['pending' => 'Por cobrar', 'overdue' => 'Vencido', 'refund' => 'Por devolver'] as $key => $label)
            <x-stat-tile :label="$label" :value="Money::format($this->summary[$key]['total'])">
                {{ $this->summary[$key]['count'] }} {{ $this->summary[$key]['count'] === 1 ? 'venta' : 'ventas' }}
            </x-stat-tile>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-4">
        <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" placeholder="Buscar por cliente o número" aria-label="Buscar ventas pendientes" class="max-w-sm" />
        <flux:select wire:model.live="status" aria-label="Estado" class="max-w-48">
            <flux:select.option value="pending">Pendientes</flux:select.option>
            <flux:select.option value="overdue">Vencidas</flux:select.option>
            <flux:select.option value="refund">Por devolver</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->sales">
        <flux:table.columns>
            <flux:table.column>Venta</flux:table.column>
            <flux:table.column>Cliente</flux:table.column>
            <flux:table.column>Vence</flux:table.column>
            <flux:table.column align="end">Pagado</flux:table.column>
            <flux:table.column align="end">Saldo</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->sales as $sale)
                @php($document = $sale->document())
                <flux:table.row :key="$sale->id">
                    <flux:table.cell>
                        {{ $sale->id }}
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $sale->created_at->timezone(config('sisventas.timezone'))->format('d/m/Y') }}</div>
                    </flux:table.cell>
                    <flux:table.cell variant="strong">{{ $sale->customerName() }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $sale->due_on?->format('d/m/Y') ?? '—' }}
                        @if ($sale->isOverdue())
                            <flux:badge size="sm" color="red">Vencida</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ $document->money($sale->paid) }}</flux:table.cell>
                    <flux:table.cell align="end" variant="strong">{{ $document->money(ltrim($sale->due(), '-')) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" :href="route('sales.show', $sale)" wire:navigate>{{ (float) $sale->due() > 0 ? 'Cobrar' : 'Devolver' }}</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center">{{ $search === '' ? 'Nada pendiente.' : 'Ninguna venta coincide con la búsqueda.' }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
