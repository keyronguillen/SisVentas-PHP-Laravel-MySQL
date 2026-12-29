<?php

use App\Actions\Cash\CloseCash;
use App\Actions\Cash\OpenCash;
use App\Actions\Cash\RegisterCashMovement;
use App\Enums\Permission;
use App\Models\CashSession;
use App\Models\Payment;
use App\Support\Fiscal;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Caja')] class extends Component {
    use WithPagination;

    public string $opening_amount = '';

    public string $direction = 'out';
    public string $amount = '';
    public string $reason = '';

    /** @var array<string, string> Lo contado de cada forma de pago. */
    public array $counted = [];
    public string $note = '';

    public function boot(): void
    {
        $this->authorize(Permission::ManageSales->value);
    }

    public function mount(): void
    {
        // Lo habitual es empezar siempre con el mismo fondo.
        $this->opening_amount = (string) (CashSession::query()->latest('id')->first()->opening_amount ?? '0.00');
    }

    #[Computed]
    public function session(): ?CashSession
    {
        return CashSession::current();
    }

    /**
     * @return LengthAwarePaginator<int, CashSession>
     */
    #[Computed]
    public function history(): LengthAwarePaginator
    {
        return CashSession::query()->whereNotNull('closed_at')->with('counts', 'user', 'closer')->orderByDesc('id')->paginate(10);
    }

    /**
     * Cobros hechos con la caja cerrada desde el último cierre.
     */
    #[Computed]
    public function outside(): int
    {
        $last = CashSession::query()->max('closed_at');

        return $last === null ? 0 : Payment::query()->whereNull('cash_session_id')->whereNull('cancelled_at')->where('paid_at', '>=', $last)->count();
    }

    public function open(OpenCash $open): void
    {
        $this->validate(['opening_amount' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999999999.99']]);

        /** @var numeric-string $amount */
        $amount = $this->opening_amount;

        $this->reset('counted', 'note', 'amount', 'reason');
        $open->handle(Auth::user(), $amount);
        unset($this->session);
        Flux::toast(variant: 'success', text: 'Caja abierta.');
    }

    public function move(RegisterCashMovement $register): void
    {
        $this->reason = trim($this->reason);
        $this->validate([
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,9999999999999.99'],
            'reason' => ['required', 'string', 'max:180'],
        ]);

        /** @var numeric-string $amount */
        $amount = $this->amount;

        $register->handle(Auth::user(), $amount, $this->reason, $this->direction === 'out');
        $this->reset('amount', 'reason');
        unset($this->session);
        Flux::toast(variant: 'success', text: 'Movimiento registrado.');
    }

    public function close(CloseCash $close): void
    {
        $this->note = trim($this->note);
        $this->validate([
            'counted' => ['array'],
            'counted.*' => ['nullable', 'numeric', 'decimal:0,2', 'between:-9999999999999.99,9999999999999.99'],
            'counted.'.CashSession::CASH => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $counted = [];

        foreach ($this->counted as $method => $amount) {
            if (is_numeric($amount)) {
                $counted[(string) $method] = (string) $amount;
            }
        }

        $session = $this->session;

        if ($session === null) {
            $this->addError('cash', 'La caja ya estaba cerrada.');

            return;
        }

        $closed = $close->handle(Auth::user(), $session, $counted, $this->note === '' ? null : $this->note);
        Flux::toast(variant: 'success', text: 'Caja cerrada.');
        $this->redirectRoute('cash.show', $closed, navigate: true);
    }
}; ?>

@php($session = $this->session)

<section class="w-full space-y-6">
    <x-page-header title="Caja" :subtitle="$session === null ? 'Cerrada' : 'Abierta por '.$session->user->name.' el '.CashSession::date($session->opened_at)" />

    @error('cash')
        <flux:callout variant="danger" icon="x-circle" :heading="$message" />
    @enderror

    @if ($session === null)
        @if ($this->outside > 0)
            <flux:callout icon="exclamation-triangle" :heading="$this->outside === 1 ? 'Hay 1 pago anotado con la caja cerrada' : 'Hay '.$this->outside.' pagos anotados con la caja cerrada'" text="Desde el último cierre. No entrarán en ningún arqueo: tenlo en cuenta al contar el fondo inicial." />
        @endif

        <form wire:submit="open" class="flex max-w-md flex-wrap items-end gap-4">
            <flux:input wire:model="opening_amount" type="number" min="0" step="0.01" label="Fondo inicial en efectivo" required />
            <flux:button type="submit" variant="primary">Abrir caja</flux:button>
        </form>
    @else
        @php($expected = $session->expected())

        @if (! $session->opened_at->timezone(config('sisventas.timezone'))->isToday())
            <flux:callout icon="clock" heading="Esta caja se abrió otro día" text="Ciérrala para que cada arqueo sea de un solo turno." />
        @endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($expected as $method => $total)
                <x-stat-tile :label="Fiscal::label('payment_methods', $method)" :value="$session->money($total)">
                    {{ $method === CashSession::CASH ? 'Con el fondo de '.$session->money($session->opening_amount) : 'Debería haber ahora' }}
                </x-stat-tile>
            @endforeach
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <form wire:submit="close" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:confirm="¿Cerrar la caja? No se puede reabrir.">
                <div>
                    <flux:heading size="lg" level="2">Cerrar caja</flux:heading>
                    <flux:text>Cuenta el efectivo, y revisa los demás importes en el datáfono, el banco o SINPE.</flux:text>
                </div>
                @foreach ($expected as $method => $total)
                    <flux:input wire:key="counted-{{ $method }}" wire:model="counted.{{ $method }}" type="number" step="0.01" :label="Fiscal::label('payment_methods', $method).' contado'" />
                @endforeach
                <flux:input wire:model="note" label="Explicación" placeholder="Obligatoria si no cuadra" maxlength="255" autocomplete="off" />
                <flux:button type="submit" variant="primary">Cerrar caja</flux:button>
            </form>

            <form wire:submit="move" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div>
                    <flux:heading size="lg" level="2">Entrada o salida de efectivo</flux:heading>
                    <flux:text>Lo que no es de una venta: un gasto, un retiro o más cambio. Para corregir un error, anota el movimiento contrario.</flux:text>
                </div>
                <flux:select wire:model="direction" label="Tipo" required>
                    <flux:select.option value="out">Salida</flux:select.option>
                    <flux:select.option value="in">Entrada</flux:select.option>
                </flux:select>
                <flux:input wire:model="amount" type="number" min="0.01" step="0.01" label="Importe" required />
                <flux:input wire:model="reason" label="Motivo" maxlength="180" autocomplete="off" required />
                <flux:button type="submit">Registrar movimiento</flux:button>
            </form>
        </div>

        <div class="space-y-3">
            <flux:heading size="lg" level="2">Movimientos</flux:heading>
            <x-cash-movements :$session />
        </div>
    @endif

    <div class="space-y-3">
        <flux:heading size="lg" level="2">Cierres anteriores</flux:heading>
        <flux:table :paginate="$this->history">
            <flux:table.columns>
                <flux:table.column>N.º</flux:table.column>
                <flux:table.column>Cierre</flux:table.column>
                <flux:table.column>Caja</flux:table.column>
                <flux:table.column align="end">Resultado</flux:table.column>
                <flux:table.column align="end">Acciones</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->history as $closed)
                    <flux:table.row :key="$closed->id">
                        <flux:table.cell>{{ $closed->id }}</flux:table.cell>
                        <flux:table.cell>
                            {{ CashSession::date($closed->closed_at) }}
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $closed->closer?->name }}</div>
                        </flux:table.cell>
                        <flux:table.cell>{{ sprintf('%03d-%05d', $closed->branch, $closed->terminal) }}</flux:table.cell>
                        <flux:table.cell align="end">
                            @if (! $closed->isBalanced() && (float) $closed->difference() === 0.0)
                                <span class="font-medium text-amber-700 dark:text-amber-400">Diferencias que se compensan</span>
                            @else
                                <x-cash-difference :session="$closed" :amount="$closed->difference()" />
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" :href="route('cash.show', $closed)" wire:navigate>Ver</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="text-center">Todavía no hay cierres.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>
</section>
