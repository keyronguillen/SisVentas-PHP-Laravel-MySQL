@props(['search', 'matches', 'forSale' => false])

@use('App\Support\Money')

<div class="relative max-w-lg">
    <flux:input
        wire:model.live.debounce.250ms="productSearch"
        wire:keydown.enter.prevent="addFromSearch"
        label="Añadir artículo"
        placeholder="Lee el código de barras o busca por nombre"
        icon="magnifying-glass"
        autocomplete="off"
    />

    @if (trim($search) !== '')
        <div class="absolute z-10 mt-1 w-full rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-600 dark:bg-zinc-700">
            @forelse ($matches as $match)
                <button
                    type="button"
                    wire:key="match-{{ $match->id }}"
                    wire:click="addProduct({{ $match->id }})"
                    class="flex w-full justify-between gap-4 rounded-md px-3 py-2 text-start text-sm hover:bg-zinc-100 focus-visible:bg-zinc-100 dark:hover:bg-zinc-600 dark:focus-visible:bg-zinc-600"
                >
                    <span class="flex items-center gap-3">
                        <x-product-photo :product="$match" />
                        <span>
                            {{ $match->name }}
                            <span class="block font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $match->code }}</span>
                        </span>
                    </span>
                    @if ($forSale)
                        <span class="text-end tabular-nums">
                            {{ Money::format($match->price) }}
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $match->stock === 0 ? 'Sin stock' : 'Stock: '.$match->stock }}</span>
                        </span>
                    @endif
                </button>
            @empty
                <p class="px-3 py-2 text-sm">Ningún artículo activo coincide.</p>
            @endforelse
        </div>
    @endif
</div>
