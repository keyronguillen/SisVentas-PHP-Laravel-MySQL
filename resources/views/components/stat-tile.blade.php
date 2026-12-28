@props(['label', 'value'])

<div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
    <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ $label }}</div>
    <div class="mt-1 text-2xl font-semibold break-words">{{ $value }}</div>
    <div class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $slot }}</div>
</div>
