@php($date = App\Models\CashSession::date(...))
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Caja n.º {{ $session->id }} - {{ config('sisventas.business_name') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite('resources/css/app.css')
    </head>
    <body class="bg-white p-4 text-black">
        <main class="mx-auto w-full max-w-[72mm] space-y-3 text-xs">
            <header class="text-center">
                <h1 class="text-base font-semibold">{{ config('sisventas.business_name') }}</h1>
                <p>{{ $session->isOpen() ? 'Caja abierta' : 'Cierre de caja' }} n.º {{ $session->id }}</p>
                <p>Caja {{ sprintf('%03d-%05d', $session->branch, $session->terminal) }}</p>
            </header>

            <div>
                <p>Apertura: {{ $date($session->opened_at) }}, {{ $session->user->name }}</p>
                @if ($session->closed_at !== null)
                    <p>Cierre: {{ $date($session->closed_at) }}, {{ $session->closer?->name }}</p>
                @endif
                <p>Fondo inicial: {{ $session->money($session->opening_amount) }}</p>
            </div>

            @foreach ($session->movements as $movement)
                @if ($loop->first)
                    <p class="font-semibold">Entradas y salidas</p>
                @endif
                <p>{{ (float) $movement->amount < 0 ? '−' : '+' }}{{ $session->money(ltrim($movement->amount, '-')) }} {{ $movement->reason }}</p>
            @endforeach

            <div class="divide-y divide-dashed divide-black border-y border-dashed border-black">
                @forelse ($session->counts as $count)
                    <dl class="grid grid-cols-2 py-1 tabular-nums">
                        <dt class="col-span-2 font-semibold">{{ $count->methodLabel() }}</dt>
                        <dt>Debía haber</dt>
                        <dd class="text-end">{{ $session->money($count->expected) }}</dd>
                        <dt>Contado</dt>
                        <dd class="text-end">{{ $session->money($count->counted) }}</dd>
                        @if ((float) $count->difference() !== 0.0)
                            <dt class="font-semibold">{{ (float) $count->difference() < 0 ? 'Falta' : 'Sobra' }}</dt>
                            <dd class="text-end font-semibold">{{ $session->money(ltrim($count->difference(), '-')) }}</dd>
                        @endif
                    </dl>
                @empty
                    <p class="py-1">Sin contar todavía.</p>
                @endforelse
            </div>

            @if ($session->note !== null)
                <p class="break-words">Explicación: {{ $session->note }}</p>
            @endif

            <p class="mt-8 border-t border-black pt-1 text-center">Firma</p>

            <button type="button" onclick="window.print()" class="w-full rounded-lg bg-zinc-800 px-4 py-2 text-sm font-medium text-white print:hidden">Imprimir</button>
        </main>
    </body>
</html>
