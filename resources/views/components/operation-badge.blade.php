@props(['cancelled', 'adjusted' => false])

<flux:badge size="sm" :color="$cancelled ? 'red' : ($adjusted ? 'amber' : 'green')">{{ $cancelled ? 'Anulada' : ($adjusted ? 'Con notas' : 'Registrada') }}</flux:badge>
