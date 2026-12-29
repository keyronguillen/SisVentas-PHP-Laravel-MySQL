@props(['product'])

{{-- Decorativa: el nombre del artículo siempre está al lado. --}}
@if ($product?->photo)
    <img src="{{ $product->photo->url() }}" alt="" loading="lazy" {{ $attributes->class('size-10 shrink-0 rounded-md bg-white object-cover ring-1 ring-zinc-200 dark:ring-zinc-600') }}>
@else
    <span {{ $attributes->class('flex size-10 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-400 dark:bg-zinc-700') }}>
        <flux:icon.photo variant="outline" class="size-5" />
    </span>
@endif
