@props(['record', 'name', 'canToggle' => true])

<div class="flex justify-end gap-1">
    <flux:button size="sm" variant="ghost" icon="pencil-square" tooltip="Editar" :aria-label="'Editar '.$name" wire:click="edit({{ $record->id }})" />

    @if ($canToggle && $record->is_active)
        <flux:button
            size="sm"
            variant="ghost"
            icon="no-symbol"
            tooltip="Desactivar"
            :aria-label="'Desactivar '.$name"
            wire:click="toggleActive({{ $record->id }})"
            wire:confirm="¿Desactivar {{ $name }}? Podrás activarlo de nuevo."
        />
    @elseif ($canToggle)
        <flux:button size="sm" variant="ghost" icon="arrow-path" tooltip="Activar" :aria-label="'Activar '.$name" wire:click="toggleActive({{ $record->id }})" />
    @endif
</div>
