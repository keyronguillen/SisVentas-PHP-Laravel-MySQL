@php($sale = $payment->sale)
@php($document = $sale->document())
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Recibo de {{ $payment->isRefund() ? 'reembolso' : 'pago' }} n.º {{ $payment->id }} - {{ $document->content['business_name'] }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite('resources/css/app.css')
    </head>
    <body class="bg-white p-4 text-black">
        <main class="mx-auto w-full max-w-[72mm] space-y-3 text-xs">
            <header class="text-center">
                <h1 class="text-base font-semibold">{{ $document->content['business_name'] }}</h1>
                @foreach ($document->issuerLines() as $line)
                    <p>{{ $line }}</p>
                @endforeach
                <p class="mt-2">Recibo de {{ $payment->isRefund() ? 'reembolso' : 'pago' }} n.º {{ $payment->id }}</p>
                <p>{{ $payment->date() }}</p>
            </header>

            @if ($payment->isCancelled())
                <p class="border-2 border-black p-1 text-center text-base font-bold">ANULADO</p>
            @endif

            <div>
                <p>Cliente: {{ $document->customerName() }}</p>
                <p>{{ $document->label() }}</p>
                <p>Venta n.º {{ $sale->id }}</p>
                <p>Atendió: {{ $payment->user->name }}</p>
            </div>

            <dl class="grid grid-cols-2 gap-1 border-y border-dashed border-black py-2 tabular-nums">
                <dt>{{ $payment->methodLabel() }}</dt>
                <dd class="text-end text-base font-semibold">{{ $document->money(ltrim($payment->amount, '-')) }}</dd>
                @if ($payment->received !== null)
                    <dt>Recibido</dt>
                    <dd class="text-end">{{ $document->money($payment->received) }}</dd>
                    <dt>Vuelto</dt>
                    <dd class="text-end">{{ $document->money((string) $payment->change()) }}</dd>
                @endif
                @if ($payment->detail !== null)
                    <dt>Referencia</dt>
                    <dd class="text-end break-words">{{ $payment->detail }}</dd>
                @endif
                <dt>{{ (float) $payment->balance < 0 ? 'Queda por devolver' : 'Saldo pendiente' }}</dt>
                <dd class="text-end">{{ $document->money(ltrim($payment->balance, '-')) }}</dd>
            </dl>

            <p class="text-center">Comprobante interno, sin validez fiscal.</p>

            <button type="button" onclick="window.print()" class="w-full rounded-lg bg-zinc-800 px-4 py-2 text-sm font-medium text-white print:hidden">Imprimir</button>
        </main>
    </body>
</html>
