@use('App\Support\Money')
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Venta n.º {{ $sale->id }} - {{ config('sisventas.business_name') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite('resources/css/app.css')
    </head>
    <body class="bg-white p-4 text-black">
        {{-- 80 mm de ancho: sirve para impresora de tiquetes y para papel normal. --}}
        <main class="mx-auto w-full max-w-[72mm] space-y-3 text-xs">
            <header class="text-center">
                <h1 class="text-base font-semibold">{{ config('sisventas.business_name') }}</h1>
                @foreach (App\Support\BusinessSettings::issuerLines() as $line)
                    <p>{{ $line }}</p>
                @endforeach
                <p class="mt-2">{{ $sale->receiptLabel() }}</p>
                <p>Venta n.º {{ $sale->id }}</p>
                <p>{{ $sale->created_at->timezone(config('sisventas.timezone'))->format('d/m/Y H:i') }}</p>
            </header>

            @if ($sale->isCancelled())
                <p class="border-2 border-black p-1 text-center text-base font-bold">ANULADA</p>
            @endif

            <div>
                <p>Cliente: {{ $sale->customerName() }}</p>
                @if ($sale->customer?->document_number)
                    <p>{{ $sale->customer->documentLabel() }}</p>
                @endif
                <p>Atendió: {{ $sale->user->name }}</p>
                @if ($sale->payment_method !== null)
                    <p>Pago: {{ $sale->paymentLabel() }}{{ $sale->payment_detail === null ? '' : ' ('.$sale->payment_detail.')' }}</p>
                @endif
            </div>

            <table class="w-full border-y border-dashed border-black tabular-nums">
                <tbody>
                    @foreach ($sale->items as $item)
                        <tr class="align-top">
                            <td class="py-1 pe-2">
                                {{ $item->product->name }}
                                <div>
                                    {{ $item->quantity }} × {{ Money::format($item->unit_price) }}
                                    @if ((float) $item->discount > 0)
                                        <br>Descuento: −{{ Money::format($item->discount) }}
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap py-1 text-end">{{ Money::format($item->total()) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <x-totals :subtotal="$sale->subtotal" :taxes="$sale->taxes()" :total="$sale->total" />

            <p class="text-center">Comprobante interno, sin validez fiscal.</p>

            <button type="button" onclick="window.print()" class="w-full rounded-lg bg-zinc-800 px-4 py-2 text-sm font-medium text-white print:hidden">Imprimir</button>
        </main>
    </body>
</html>
