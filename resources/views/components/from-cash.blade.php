{{-- Casilla para anotar en la caja un pago en efectivo a un proveedor. Solo si hay caja abierta y puede usarla. --}}
@props(['method', 'label'])

@if ($method === App\Models\CashSession::CASH && auth()->user()->can(App\Enums\Permission::ManageSales->value) && App\Models\CashSession::current() !== null)
    <flux:checkbox wire:model="from_cash" :$label />
@endif
<flux:error name="cash" />
