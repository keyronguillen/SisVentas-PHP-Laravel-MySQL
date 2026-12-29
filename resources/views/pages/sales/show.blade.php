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

        Flux::toast(variant: 'success', text: $this->sale->notes()->isEmpty() ? 'Venta anulada. Sus unidades volvieron al stock.' : 'Venta anulada con una nota de crédito. Sus unidades volvieron al stock.');
    }
}; ?>

@php($document = $sale->document())
@php($content = $document->content)

<section class="w-full space-y-6">
    <x-page-header :title="'Venta n.º '.$sale->id" :subtitle="$document->label()">
        <div class="flex flex-wrap gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('sales.index')" wire:navigate>Ventas</flux:button>
            <flux:button icon="printer" :href="route('sales.receipt', $sale)" target="_blank">Comprobante</flux:button>
            <flux:button icon="document-text" :href="route('sales.pdf', $sale)" target="_blank">PDF</flux:button>
            @if (! $sale->isCancelled() && auth()->user()->can(Permission::CancelSales->value))
                @if ($sale->number !== null)
                    <flux:button icon="pencil-square" :href="route('sales.note', $sale)" wire:navigate>Corregir</flux:button>
                @endif
                <flux:button variant="danger" wire:click="cancel" :wire:confirm="$sale->number === null ? '¿Anular esta venta? Sus unidades volverán al stock y no se puede deshacer.' : '¿Anular esta venta? Se emitirá una nota de crédito por lo que queda de ella, sus unidades volverán al stock y no se puede deshacer.'">Anular</flux:button>
            @endif
        </div>
    </x-page-header>

    @error('sale')
        <flux:callout variant="danger" icon="x-circle" :heading="$message" />
    @enderror

    @foreach ($sale->documents->reject->isIntact() as $altered)
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$altered->label().' no coincide con lo que se emitió'" text="Alguien cambió sus datos directamente en la base de datos. Recupera el original de una copia de seguridad." />
    @endforeach

    <dl class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-5">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Cliente</dt>
            <dd class="font-medium">{{ $document->customerName() }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Fecha</dt>
            <dd class="font-medium">{{ $document->date() }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Vendida por</dt>
            <dd class="font-medium">{{ $content['seller'] }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Forma de pago</dt>
            <dd class="font-medium">{{ $content['payment']['label'] ?? 'Sin registrar' }}</dd>
            @if (($content['payment']['detail'] ?? null) !== null)
                <dd class="break-words">{{ $content['payment']['detail'] }}</dd>
            @endif
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Estado</dt>
            <dd>
                <x-operation-badge :cancelled="$sale->isCancelled()" :adjusted="$sale->isAdjusted()" />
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
            @foreach ($content['lines'] as $line)
                <flux:table.row :key="$line['item_id']">
                    <flux:table.cell class="font-mono">{{ $line['code'] }}</flux:table.cell>
                    <flux:table.cell variant="strong">{{ $line['name'] }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $line['quantity'] }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $document->money($line['unit_price']) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $document->money($line['discount']) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::rate($line['tax_rate']) }} %</flux:table.cell>
                    <flux:table.cell align="end">{{ $document->money($line['base']) }}</flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <x-totals :subtotal="$document->subtotal" :taxes="$document->taxes()" :total="$document->total" :currency="$document->currency" />

    @if ($sale->notes()->isNotEmpty())
        <div class="space-y-3">
            <flux:heading size="lg" level="2">Notas</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Documento</flux:table.column>
                    <flux:table.column>Motivo</flux:table.column>
                    <flux:table.column align="end">Total</flux:table.column>
                    <flux:table.column align="end">Acciones</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($sale->notes() as $note)
                        <flux:table.row :key="'note-'.$note->id">
                            <flux:table.cell variant="strong">
                                {{ $note->label() }}
                                <div class="text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $note->date() }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="min-w-40 whitespace-normal">
                                {{ $note->content['note']['label'] }}
                                @if ($note->content['note']['reason'] !== $note->content['note']['label'])
                                    <div class="break-words text-xs">{{ $note->content['note']['reason'] }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end">{{ $note->type === 'credit_note' ? '−' : '+' }}{{ $note->money($note->total) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost" :href="route('documents.receipt', $note)" target="_blank">Imprimir</flux:button>
                                <flux:button size="sm" variant="ghost" :href="route('documents.pdf', $note)" target="_blank">PDF</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            <p class="text-end font-semibold tabular-nums">Total después de notas: <span data-test="balance">{{ $document->money($sale->balance()) }}</span></p>
        </div>
    @endif
</section>
