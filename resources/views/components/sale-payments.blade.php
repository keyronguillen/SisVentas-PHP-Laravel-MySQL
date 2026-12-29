{{-- Pagos de una venta y formulario para cobrar o devolver lo que falte. Usa pay() y cancelPayment() de la página. --}}
@props(['sale', 'document', 'method', 'amount', 'received'])

@use('App\Enums\Permission')
@use('App\Models\CashSession')
@use('App\Support\Fiscal')

@php($due = (float) $sale->due())
@php($isAdmin = auth()->user()->can(Permission::CancelSales->value))

@if ($sale->payments->isNotEmpty() || $due !== 0.0)
    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:heading size="lg" level="2">Pagos</flux:heading>
            @if ($due > 0)
                <flux:badge :color="$sale->isOverdue() ? 'red' : 'amber'">{{ $sale->isOverdue() ? 'Vencida' : 'Pendiente' }}: {{ $document->money($sale->due()) }}</flux:badge>
            @elseif ($due < 0)
                <flux:badge color="amber">Por devolver al cliente: {{ $document->money(ltrim($sale->due(), '-')) }}</flux:badge>
            @else
                <flux:badge color="green">Pagada</flux:badge>
            @endif
        </div>

        @error('payment')
            <flux:callout variant="danger" icon="x-circle" :heading="$message" />
        @enderror

        @if ($sale->payments->isNotEmpty())
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Fecha</flux:table.column>
                    <flux:table.column>Forma de pago</flux:table.column>
                    <flux:table.column align="end">Importe</flux:table.column>
                    <flux:table.column align="end">Acciones</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($sale->payments as $payment)
                        <flux:table.row :key="'payment-'.$payment->id">
                            <flux:table.cell>
                                {{ $payment->date() }}
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $payment->user->name }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="min-w-32 whitespace-normal">
                                {{ $payment->methodLabel() }}
                                @if ($payment->detail !== null)
                                    <div class="break-words text-xs">{{ $payment->detail }}</div>
                                @endif
                                @if ($payment->received !== null)
                                    <div class="text-xs">Recibido {{ $document->money($payment->received) }}, vuelto {{ $document->money((string) $payment->change()) }}</div>
                                @endif
                                @if ($payment->isCancelled())
                                    <flux:badge size="sm" color="red">Anulado</flux:badge>
                                @elseif ($payment->isRefund())
                                    <flux:badge size="sm">Reembolso</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" @class(['line-through' => $payment->isCancelled()])>{{ $payment->isRefund() ? '−' : '' }}{{ $document->money(ltrim($payment->amount, '-')) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                @unless ($payment->isCancelled())
                                    <flux:button size="sm" variant="ghost" :href="route('payments.receipt', $payment)" target="_blank">Recibo</flux:button>
                                    @if ($isAdmin)
                                        <flux:button size="sm" variant="ghost" wire:click="cancelPayment({{ $payment->id }})" wire:confirm="¿Anular este pago? Dejará de contar en lo cobrado y no se puede deshacer.">Anular pago</flux:button>
                                    @endif
                                @endunless
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif

        @if ($due > 0 || ($due < 0 && $isAdmin))
            <x-cash-closed-notice />
            <form wire:submit="pay({{ $due < 0 ? 'true' : 'false' }})" class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <flux:select wire:model.live="method" label="Forma de pago" required>
                    @foreach (Fiscal::paymentMethods() as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="detail" label="Referencia" placeholder="Opcional, salvo con «Otro»" maxlength="100" autocomplete="off" />
                <flux:input wire:model.live.debounce.300ms="amount" type="number" min="0.01" :max="ltrim($sale->due(), '-')" step="0.01" label="Importe" required />
                @if ($due > 0 && $method === CashSession::CASH)
                    <flux:input wire:model.live.debounce.300ms="received" type="number" min="0.01" step="0.01" label="Efectivo recibido" placeholder="Opcional" />
                @endif
                <flux:button type="submit" variant="primary">{{ $due < 0 ? 'Registrar reembolso' : 'Registrar pago' }}</flux:button>
                @if ($due > 0 && $method === CashSession::CASH)
                    <x-change-hint class="col-span-full" :$amount :$received :currency="$document->currency" />
                @endif
            </form>
        @elseif ($due < 0)
            <flux:text>Un administrador debe registrar el reembolso.</flux:text>
        @endif
    </div>
@endif
