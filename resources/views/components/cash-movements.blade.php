{{-- Cobros, reembolsos y movimientos de efectivo de una caja, del último al primero. --}}
@props(['session'])

@php
    $session->loadMissing('payments.sale.customer', 'payments.user', 'movements.user');
    $rows = $session->payments->map(fn ($payment) => [
        'key' => 'p'.$payment->id, 'at' => $payment->paid_at, 'user' => $payment->user->name, 'sale' => $payment->sale,
        'text' => $payment->isRefund() ? 'Reembolso' : 'Cobro', 'detail' => $payment->sale->customerName(),
        'method' => $payment->methodLabel(), 'amount' => $payment->amount, 'cancelled' => $payment->isCancelled(),
    ])->toBase()->merge($session->movements->map(fn ($movement) => [
        'key' => 'm'.$movement->id, 'at' => $movement->created_at, 'user' => $movement->user->name, 'sale' => null,
        'text' => (float) $movement->amount < 0 ? 'Salida' : 'Entrada', 'detail' => $movement->reason,
        'method' => App\Support\Fiscal::label('payment_methods', App\Models\CashSession::CASH), 'amount' => $movement->amount, 'cancelled' => false,
    ]))->reverse()->sortByDesc('at')->values();
@endphp

<flux:table>
    <flux:table.columns>
        <flux:table.column>Hora</flux:table.column>
        <flux:table.column>Concepto</flux:table.column>
        <flux:table.column>Forma de pago</flux:table.column>
        <flux:table.column align="end">Importe</flux:table.column>
    </flux:table.columns>
    <flux:table.rows>
        @forelse ($rows as $row)
            <flux:table.row :key="$row['key']">
                <flux:table.cell>
                    {{ App\Models\CashSession::date($row['at']) }}
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $row['user'] }}</div>
                </flux:table.cell>
                <flux:table.cell class="min-w-40 whitespace-normal">
                    <span class="font-medium">{{ $row['text'] }}</span>
                    @if ($row['sale'] !== null)
                        <flux:link :href="route('sales.show', $row['sale'])" wire:navigate>venta n.º {{ $row['sale']->id }}</flux:link>
                    @endif
                    @if ($row['cancelled'])
                        <flux:badge size="sm" color="red">Anulado</flux:badge>
                    @endif
                    <div class="break-words text-xs">{{ $row['detail'] }}</div>
                </flux:table.cell>
                <flux:table.cell>{{ $row['method'] }}</flux:table.cell>
                <flux:table.cell align="end" @class(['line-through' => $row['cancelled']])>{{ (float) $row['amount'] < 0 ? '−' : '' }}{{ $session->money(ltrim($row['amount'], '-')) }}</flux:table.cell>
            </flux:table.row>
        @empty
            <flux:table.row>
                <flux:table.cell colspan="4" class="text-center">Todavía no hay movimientos.</flux:table.cell>
            </flux:table.row>
        @endforelse
    </flux:table.rows>
</flux:table>
