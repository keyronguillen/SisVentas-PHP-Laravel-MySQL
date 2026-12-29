@use('App\Support\Money')
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>Venta n.º {{ $sale->id }} - {{ config('sisventas.business_name') }}</title>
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
                    <h1>{{ config('sisventas.business_name') }}</h1>
                    @foreach (App\Support\BusinessSettings::issuerLines() as $line)
                        <p class="muted">{{ $line }}</p>
                    @endforeach
                </td>
                <td class="end">
                    <p><strong>{{ $sale->receiptLabel() }}</strong></p>
                    <p>Venta n.º {{ $sale->id }}</p>
                    <p>{{ $sale->created_at->timezone(config('sisventas.timezone'))->format('d/m/Y H:i') }}</p>
                </td>
            </tr>
        </table>

        @if ($sale->isCancelled())
            <div class="cancelled">ANULADA</div>
        @endif

        <table style="margin-top: 5mm">
            <tr>
                <td>
                    <p class="muted">Cliente</p>
                    <p><strong>{{ $sale->customerName() }}</strong></p>
                    @if ($sale->customer?->document_number)
                        <p>{{ $sale->customer->documentLabel() }}</p>
                    @endif
                </td>
                <td>
                    <p class="muted">Atendió</p>
                    <p>{{ $sale->user->name }}</p>
                </td>
                @if ($sale->payment_method !== null)
                    <td>
                        <p class="muted">Forma de pago</p>
                        <p>{{ $sale->paymentLabel() }}</p>
                        @if ($sale->payment_detail !== null)
                            <p>{{ $sale->payment_detail }}</p>
                        @endif
                    </td>
                @endif
            </tr>
        </table>

        <table class="items">
            <thead>
                <tr><th>Código</th><th>Artículo</th><th class="end">Cant.</th><th class="end">Precio</th><th class="end">Desc.</th><th class="end">Imp.</th><th class="end">Importe</th></tr>
            </thead>
            <tbody>
                @foreach ($sale->items as $item)
                    <tr>
                        <td>{{ $item->product->code }}</td>
                        <td>{{ $item->product->name }}</td>
                        <td class="end">{{ $item->quantity }}</td>
                        <td class="end">{{ Money::format($item->unit_price) }}</td>
                        <td class="end">{{ Money::format($item->discount) }}</td>
                        <td class="end">{{ Money::rate($item->tax_rate) }} %</td>
                        <td class="end">{{ Money::format($item->total()) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals">
            <tr><td>Subtotal</td><td class="end">{{ Money::format($sale->subtotal) }}</td></tr>
            @foreach ($sale->taxes() as $tax)
                <tr><td>Impuesto ({{ Money::rate($tax['rate']) }} %)</td><td class="end">{{ Money::format($tax['tax']) }}</td></tr>
            @endforeach
            <tr class="grand"><td>Total</td><td class="end">{{ Money::format($sale->total) }}</td></tr>
        </table>

        <p class="note muted">Comprobante interno, sin validez fiscal.</p>
    </body>
</html>
