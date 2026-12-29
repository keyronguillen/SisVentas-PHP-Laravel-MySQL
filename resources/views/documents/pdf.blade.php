@use('App\Support\Money')
@php($sale = $document->sale)
@php($content = $document->content)
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>{{ $document->label() }} - {{ $content['business_name'] }}</title>
        <style>
            @page { margin: 18mm 16mm; }
            body { font-size: 9pt; color: #191919; }
            h1 { margin: 0; font-size: 16pt; }
            p { margin: 0 0 1mm; }
            table { width: 100%; border-collapse: collapse; }
            td, th { padding: 1.5mm 1mm; vertical-align: top; text-align: left; }
            .muted { color: #555; }
            .end { text-align: right; white-space: nowrap; }
            .cancelled { margin: 5mm 0 0; padding: 2mm; border: 0.6mm solid #191919; text-align: center; font-size: 14pt; font-weight: bold; }
            .items { margin-top: 7mm; }
            .items th { border-bottom: 0.4mm solid #191919; }
            .items td { border-bottom: 0.2mm solid #ccc; }
            .items tr { page-break-inside: avoid; }
            .totals { width: 75mm; margin: 5mm 0 0 auto; page-break-inside: avoid; }
            .grand td { border-top: 0.4mm solid #191919; font-size: 12pt; font-weight: bold; }
            .note { margin-top: 10mm; text-align: center; }
        </style>
    </head>
    <body>
        <table>
            <tr>
                <td>
                    <h1>{{ $content['business_name'] }}</h1>
                    @foreach ($document->issuerLines() as $line)
                        <p class="muted">{{ $line }}</p>
                    @endforeach
                </td>
                <td class="end">
                    <p><strong>{{ $document->label() }}</strong></p>
                    <p>Venta n.º {{ $sale->id }}</p>
                    <p>{{ $document->date() }}</p>
                </td>
            </tr>
        </table>

        @if ($sale->isCancelled() && ! $document->isNote())
            <div class="cancelled">ANULADA</div>
        @endif
        @unless ($document->isIntact())
            <div class="cancelled">DOCUMENTO ALTERADO</div>
        @endunless

        <table style="margin-top: 5mm">
            <tr>
                <td>
                    <p class="muted">Cliente</p>
                    <p><strong>{{ $document->customerName() }}</strong></p>
                    @if ($content['customer']['document'] ?? null)
                        <p>{{ $content['customer']['document'] }}</p>
                    @endif
                </td>
                <td>
                    <p class="muted">Atendió</p>
                    <p>{{ $content['seller'] }}</p>
                </td>
                @if ($document->paymentLines() !== [] || $document->dueDate() !== null)
                    <td>
                        <p class="muted">Forma de pago</p>
                        @if ($document->dueDate() !== null)
                            <p>Crédito, vence el {{ $document->dueDate() }}</p>
                        @endif
                        @foreach ($document->paymentLines() as $payment)
                            <p>{{ $payment }}</p>
                        @endforeach
                    </td>
                @endif
            </tr>
        </table>

        @if ($content['note'] !== null)
            <div style="margin-top: 4mm">
                <p class="muted">Corrige a</p>
                @foreach ($content['note']['references'] as $reference)
                    <p>{{ $reference['label'] }}</p>
                @endforeach
                <p class="muted" style="margin-top: 2mm">Motivo</p>
                <p>{{ $content['note']['label'] }}{{ $content['note']['reason'] === $content['note']['label'] ? '' : ': '.$content['note']['reason'] }}</p>
            </div>
        @endif

        <table class="items">
            <thead>
                <tr><th>Código</th><th>Artículo</th><th class="end">Cant.</th><th class="end">Precio</th><th class="end">Desc.</th><th class="end">Imp.</th><th class="end">Importe</th></tr>
            </thead>
            <tbody>
                @foreach ($content['lines'] as $line)
                    <tr>
                        <td>{{ $line['code'] }}</td>
                        <td>{{ $line['name'] }}</td>
                        <td class="end">{{ $line['quantity'] }}</td>
                        <td class="end">{{ $document->money($line['unit_price']) }}</td>
                        <td class="end">{{ $document->money($line['discount']) }}</td>
                        <td class="end">{{ Money::rate($line['tax_rate']) }} %</td>
                        <td class="end">{{ $document->money($line['base']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals">
            <tr><td>Subtotal</td><td class="end">{{ $document->money($document->subtotal) }}</td></tr>
            @foreach ($document->taxes() as $tax)
                <tr><td>Impuesto ({{ Money::rate($tax['rate']) }} %)</td><td class="end">{{ $document->money($tax['tax']) }}</td></tr>
            @endforeach
            <tr class="grand"><td>Total</td><td class="end">{{ $document->money($document->total) }}</td></tr>
        </table>

        @if (! $document->isNote() && $sale->notes()->isNotEmpty())
            <p style="margin-top: 6mm"><strong>Notas emitidas sobre este comprobante</strong></p>
            @foreach ($sale->notes() as $note)
                <p>{{ $note->label() }}, {{ $note->date() }}: {{ $note->type === 'credit_note' ? '−' : '+' }}{{ $note->money($note->total) }}</p>
            @endforeach
        @endif

        <p class="note muted">Comprobante interno, sin validez fiscal.</p>
    </body>
</html>
