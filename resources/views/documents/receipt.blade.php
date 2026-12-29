@use('App\Support\Money')
@php($sale = $document->sale)
@php($content = $document->content)
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>{{ $document->label() }} - {{ $content['business_name'] }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite('resources/css/app.css')
    </head>
    <body class="bg-white p-4 text-black">
        {{-- 80 mm de ancho: sirve para impresora de tiquetes y para papel normal. --}}
        <main class="mx-auto w-full max-w-[72mm] space-y-3 text-xs">
            <header class="text-center">
                <h1 class="text-base font-semibold">{{ $content['business_name'] }}</h1>
                @foreach ($document->issuerLines() as $line)
                    <p>{{ $line }}</p>
                @endforeach
                <p class="mt-2">{{ $document->label() }}</p>
                <p>Venta n.º {{ $sale->id }}</p>
                <p>{{ $document->date() }}</p>
            </header>

            @if ($sale->isCancelled() && ! $document->isNote())
                <p class="border-2 border-black p-1 text-center text-base font-bold">ANULADA</p>
            @endif
            @unless ($document->isIntact())
                <p class="border-2 border-black p-1 text-center text-base font-bold">DOCUMENTO ALTERADO</p>
            @endunless

            <div>
                <p>Cliente: {{ $document->customerName() }}</p>
                @if ($content['customer']['document'] ?? null)
                    <p>{{ $content['customer']['document'] }}</p>
                @endif
                <p>Atendió: {{ $content['seller'] }}</p>
                @if ($document->dueDate() !== null)
                    <p>Crédito, vence el {{ $document->dueDate() }}</p>
                @endif
                @foreach ($document->paymentLines() as $payment)
                    <p>Pago: {{ $payment }}</p>
                @endforeach
            </div>

            @if ($content['note'] !== null)
                <div>
                    @foreach ($content['note']['references'] as $reference)
                        <p>Corrige a: {{ $reference['label'] }}</p>
                    @endforeach
                    <p>Motivo: {{ $content['note']['label'] }}{{ $content['note']['reason'] === $content['note']['label'] ? '' : ' ('.$content['note']['reason'].')' }}</p>
                </div>
            @endif

            <table class="w-full border-y border-dashed border-black tabular-nums">
                <tbody>
                    @foreach ($content['lines'] as $line)
                        <tr class="align-top">
                            <td class="py-1 pe-2">
                                {{ $line['name'] }}
                                <div>
                                    {{ $line['quantity'] }} × {{ $document->money($line['unit_price']) }}
                                    @if ((float) $line['discount'] > 0)
                                        <br>Descuento: −{{ $document->money($line['discount']) }}
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap py-1 text-end">{{ $document->money($line['base']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <x-totals :subtotal="$document->subtotal" :taxes="$document->taxes()" :total="$document->total" :currency="$document->currency" />

            @foreach ($document->changeLines() as $line)
                <dl class="grid grid-cols-2 tabular-nums">
                    <dt>Recibido en efectivo</dt>
                    <dd class="text-end">{{ $document->money($line['received']) }}</dd>
                    <dt class="font-semibold">Vuelto</dt>
                    <dd class="text-end font-semibold">{{ $document->money($line['change']) }}</dd>
                </dl>
            @endforeach

            @if (! $document->isNote() && $sale->notes()->isNotEmpty())
                <div>
                    <p class="font-semibold">Notas emitidas</p>
                    @foreach ($sale->notes() as $note)
                        <p>{{ $note->label() }}: {{ $note->type === 'credit_note' ? '−' : '+' }}{{ $note->money($note->total) }}</p>
                    @endforeach
                </div>
            @endif

            <p class="text-center">Comprobante interno, sin validez fiscal.</p>

            <button type="button" onclick="window.print()" class="w-full rounded-lg bg-zinc-800 px-4 py-2 text-sm font-medium text-white print:hidden">Imprimir</button>
        </main>
    </body>
</html>
