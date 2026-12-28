@props(['title', 'days', 'color', 'empty'])

@use('App\Support\ChartScale')
@use('App\Support\Money')

@php
    $values = array_map(fn (array $day): float => (float) $day['total'], $days);
    $ticks = ChartScale::ticks(max($values));
    $top = end($ticks);
    $count = count($days);
    // Fechas del eje contadas desde hoy hacia atrás, para que hoy siempre aparezca.
    $every = max(1, (int) ceil($count / 5));
    $every = $count <= 7 ? 1 : $every;
    $points = array_map(fn (array $day): array => [
        'date' => $day['date']->translatedFormat('D j M'),
        'total' => Money::format($day['total']),
    ], $days);
@endphp

<figure {{ $attributes->class('min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700') }}>
    <figcaption><flux:heading level="2">{{ $title }}</flux:heading></figcaption>

    @if ($top == 0)
        <p class="flex h-56 items-center justify-center text-sm text-zinc-500 dark:text-zinc-400">{{ $empty }}</p>
    @else
        <div class="mt-6 grid grid-cols-[auto_1fr] gap-x-3 pe-3 text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
            <div class="relative h-48" aria-hidden="true">
                {{-- El texto invisible reserva el ancho de la marca mayor. --}}
                <span class="invisible whitespace-nowrap">{{ ChartScale::label($top, $top) }}</span>
                @foreach ($ticks as $tick)
                    <span class="absolute end-0 translate-y-1/2 whitespace-nowrap" style="bottom: {{ $tick / $top * 100 }}%">{{ ChartScale::label($tick, $top) }}</span>
                @endforeach
            </div>

            <div
                x-data="{ points: @js($points), active: null }"
                x-on:pointerleave="active = null"
                x-on:blur="active = null"
                x-on:focus="active ??= points.length - 1"
                x-on:keydown.left.prevent="active = Math.max(0, (active ?? points.length) - 1)"
                x-on:keydown.right.prevent="active = Math.min(points.length - 1, (active ?? -1) + 1)"
                class="relative h-48 rounded-sm outline-offset-4"
                tabindex="0"
                role="group"
                aria-label="{{ $title }}. Usa las flechas izquierda y derecha para recorrer los días."
            >
                @foreach ($ticks as $tick)
                    <div @class(['absolute inset-x-0 h-px', 'bg-zinc-200 dark:bg-zinc-700' => $tick > 0, 'bg-zinc-400 dark:bg-zinc-500' => $tick == 0]) style="bottom: {{ $tick / $top * 100 }}%"></div>
                @endforeach

                <div class="absolute inset-0 flex">
                    @foreach ($values as $index => $value)
                        <div class="flex min-w-0 flex-1 items-end justify-center px-px" x-on:pointerenter="active = {{ $index }}" x-on:pointerdown="active = {{ $index }}">
                            @if ($value > 0)
                                <div @class(['min-h-0.5 w-full max-w-6 rounded-t', $color]) x-bind:class="active !== null && active !== {{ $index }} && 'opacity-50'" style="height: {{ $value / $top * 100 }}%"></div>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- El recuadro se desplaza según su posición para no salirse por los lados. --}}
                <div
                    x-cloak
                    x-show="active !== null"
                    x-bind:style="active !== null && { left: `${(active + 0.5) / points.length * 100}%`, transform: `translateX(-${active / Math.max(1, points.length - 1) * 100}%)` }"
                    class="pointer-events-none absolute -top-4 z-10 whitespace-nowrap rounded-lg border border-zinc-200 bg-white px-3 py-2 shadow-md dark:border-zinc-600 dark:bg-zinc-700"
                    aria-live="polite"
                >
                    <div class="text-sm font-semibold text-zinc-800 dark:text-white" x-text="points[active]?.total"></div>
                    <div class="dark:text-zinc-300" x-text="points[active]?.date"></div>
                </div>
            </div>

            <div></div>
            <div class="mt-2 flex h-4" aria-hidden="true">
                @foreach ($days as $index => $day)
                    <div class="flex min-w-0 flex-1 justify-center">
                        @if (($count - 1 - $index) % $every === 0)
                            <span class="whitespace-nowrap">{{ $day['date']->translatedFormat('j M') }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <details class="mt-4 text-sm" wire:ignore.self>
            <summary class="cursor-pointer text-zinc-500 dark:text-zinc-400">Ver como tabla</summary>
            <div class="mt-2 max-h-64 overflow-y-auto">
                <table class="w-full tabular-nums">
                    <thead class="text-zinc-500 dark:text-zinc-400"><tr><th class="py-1 text-start font-medium">Día</th><th class="py-1 text-end font-medium">Total</th></tr></thead>
                    <tbody>
                        @foreach (array_reverse($points) as $point)
                            <tr class="border-t border-zinc-200 dark:border-zinc-700"><td class="py-1">{{ $point['date'] }}</td><td class="py-1 text-end">{{ $point['total'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</figure>
