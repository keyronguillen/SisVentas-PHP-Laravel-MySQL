{{-- Arqueo de una caja cerrada. --}}
@props(['session'])

<flux:table>
    <flux:table.columns>
        <flux:table.column>Forma de pago</flux:table.column>
        <flux:table.column align="end">Debía haber</flux:table.column>
        <flux:table.column align="end">Contado</flux:table.column>
        <flux:table.column align="end">Diferencia</flux:table.column>
    </flux:table.columns>
    <flux:table.rows>
        @foreach ($session->counts as $count)
            <flux:table.row :key="$count->id">
                <flux:table.cell variant="strong">{{ $count->methodLabel() }}</flux:table.cell>
                <flux:table.cell align="end">{{ $session->money($count->expected) }}</flux:table.cell>
                <flux:table.cell align="end">{{ $session->money($count->counted) }}</flux:table.cell>
                <flux:table.cell align="end"><x-cash-difference :$session :amount="$count->difference()" /></flux:table.cell>
            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>
