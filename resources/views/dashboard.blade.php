<x-layouts::app :title="__('Dashboard')">
    <div class="space-y-6">
        <div>
            <flux:heading size="xl" level="1">Hola, {{ auth()->user()->name }}</flux:heading>
            <flux:subheading>Tu rol: {{ auth()->user()->role->label() }}</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-3">
            @foreach (App\Support\Navigation::for(auth()->user()) as $module)
                <flux:button :href="route($module['route'])" :icon="$module['icon']" wire:navigate>{{ $module['label'] }}</flux:button>
            @endforeach
        </div>
    </div>
</x-layouts::app>
