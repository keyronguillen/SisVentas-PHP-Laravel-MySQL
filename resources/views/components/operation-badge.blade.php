@props(['cancelled'])

<flux:badge size="sm" :color="$cancelled ? 'red' : 'green'">{{ $cancelled ? 'Anulada' : 'Registrada' }}</flux:badge>
