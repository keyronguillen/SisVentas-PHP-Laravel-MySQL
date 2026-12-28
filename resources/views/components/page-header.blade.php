@props(['title', 'subtitle'])

<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <flux:heading size="xl" level="1">{{ $title }}</flux:heading>
        <flux:subheading>{{ $subtitle }}</flux:subheading>
    </div>

    {{ $slot }}
</div>
