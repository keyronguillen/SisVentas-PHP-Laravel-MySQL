@props(['active'])

<flux:badge size="sm" :color="$active ? 'green' : 'zinc'">{{ $active ? 'Activo' : 'Inactivo' }}</flux:badge>
