<x-layouts::app :title="__('Dashboard')">
    <div class="space-y-6">
        <div>
            <flux:heading size="xl" level="1">Hola, {{ auth()->user()->name }}</flux:heading>
            <flux:subheading>Tu rol: {{ auth()->user()->role->label() }}</flux:subheading>
        </div>

        @can(App\Enums\Permission::ManageUsers->value)
            <flux:button :href="route('users.index')" icon="users" wire:navigate>Gestionar usuarios</flux:button>
        @else
            <flux:text>Todavía no hay módulos disponibles para tu rol.</flux:text>
        @endcan
    </div>
</x-layouts::app>
