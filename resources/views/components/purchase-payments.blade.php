{{-- Pagos de una compra y formulario para pagar o recuperar lo que falte. Usa pay() y cancelPayment() de la página. --}}
@props(['purchase', 'method'])

@use('App\Support\Fiscal')
@use('App\Support\Money')

@php($due = (float) $purchase->due())

@if ($purchase->payments->isNotEmpty() || $due !== 0.0)
    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:heading size="lg" level="2">Pagos</flux:heading>
            @if ($due > 0)
                <flux:badge :color="$purchase->isOverdue() ? 'red' : 'amber'">{{ $purchase->isOverdue() ? 'Vencida' : 'Pendiente' }}: {{ Money::format($purchase->due()) }}</flux:badge>
            @elseif ($due < 0)
                <flux:badge color="amber">Por recuperar del proveedor: {{ Money::format(ltrim($purchase->due(), '-')) }}</flux:badge>
            @else
                <flux:badge color="green">{{ $purchase->isCancelled() ? 'Sin saldo' : 'Pagada' }}</flux:badge>
            @endif
        </div>

        @error('payment')
            <flux:callout variant="danger" icon="x-circle" :heading="$message" />
        @enderror

        @if ($purchase->payments->isNotEmpty())
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Fecha</flux:table.column>
                    <flux:table.column>Forma de pago</flux:table.column>
                    <flux:table.column align="end">Importe</flux:table.column>
                    <flux:table.column align="end">Acciones</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($purchase->payments as $payment)
                        <flux:table.row :key="'payment-'.$payment->id">
                            <flux:table.cell>
                                {{ $payment->date() }}
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $payment->user->name }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="min-w-32 whitespace-normal">
                                {{ $payment->methodLabel() }}{{ $payment->cash_movement_id === null ? '' : ', por caja' }}
                                @if ($payment->detail !== null)
                                    <div class="break-words text-xs">{{ $payment->detail }}</div>
                                @endif
                                @if ($payment->isCancelled())
                                    <flux:badge size="sm" color="red">Anulado</flux:badge>
                                    <div class="text-xs">Por {{ $payment->canceller?->name }}</div>
                                @elseif ($payment->isRefund())
                                    <flux:badge size="sm">Devolución</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" @class(['line-through' => $payment->isCancelled()])>{{ $payment->isRefund() ? '−' : '' }}{{ Money::format(ltrim($payment->amount, '-')) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                @unless ($payment->isCancelled())
                                    <flux:button size="sm" variant="ghost" wire:click="cancelPayment({{ $payment->id }})" wire:confirm="¿Anular este pago? Dejará de contar en lo pagado y no se puede deshacer.">Anular pago</flux:button>
                                @endunless
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif

        @if ($due !== 0.0)
            <form wire:submit="pay({{ $due < 0 ? 'true' : 'false' }})" class="space-y-4">
                <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <flux:select wire:model.live="method" label="Forma de pago" required>
                        @foreach (Fiscal::paymentMethods() as $key => $label)
                            <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="detail" label="Referencia" placeholder="Opcional, salvo con «Otro»" maxlength="100" autocomplete="off" />
                    <flux:input wire:model="amount" type="number" min="0.01" :max="ltrim($purchase->due(), '-')" step="0.01" label="Importe" required />
                    <flux:button type="submit" variant="primary">{{ $due < 0 ? 'Registrar devolución' : 'Registrar pago' }}</flux:button>
                </div>
                <x-from-cash :$method :label="$due < 0 ? 'Entra en la caja' : 'Sale de la caja'" />
            </form>
        @endif
    </div>
@endif
