<?php

use App\Enums\Permission;
use App\Support\BusinessSettings;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Ajustes')] class extends Component {
    public string $business_name = '';
    public string $currency = '';
    public string $tax_rate = '';
    public string $timezone = '';
    public string $paper = '';
    public string $low_stock = '';

    public function boot(): void
    {
        $this->authorize(Permission::ManageSettings->value);
    }

    public function mount(): void
    {
        foreach (BusinessSettings::NAMES as $name) {
            $this->{$name} = (string) config("sisventas.{$name}");
        }
    }

    /**
     * Incluye la moneda del .env aunque no esté en la lista.
     *
     * @return array<string, string>
     */
    public function currencies(): array
    {
        $current = config()->string('sisventas.currency');

        return config()->array('sisventas.currencies') + [$current => $current];
    }

    public function save(): void
    {
        $this->business_name = trim($this->business_name);

        BusinessSettings::save($this->validate([
            'business_name' => ['required', 'string', 'max:60'],
            'currency' => ['required', Rule::in(array_keys($this->currencies()))],
            'tax_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'timezone' => ['required', 'timezone:all'],
            'paper' => ['required', Rule::in(['letter', 'a4'])],
            'low_stock' => ['required', 'integer', 'between:0,100000'],
        ]));

        Flux::toast(variant: 'success', text: 'Ajustes guardados.');
    }
}; ?>

<section class="w-full max-w-2xl space-y-6">
    <x-page-header title="Ajustes" subtitle="Datos del negocio para todo el sistema" />

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="business_name" label="Nombre del negocio" description="Aparece en los comprobantes." maxlength="60" required autocomplete="organization" />

        <flux:select wire:model="currency" label="Moneda" description="Cambiarla no convierte los importes ya guardados: solo cambia cómo se muestran.">
            @foreach ($this->currencies() as $code => $label)
                <flux:select.option :value="$code">{{ $code === $label ? $code : $label.' ('.$code.')' }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="tax_rate" label="Impuesto (%)" description="Se suma al precio de venta. Las ventas ya registradas conservan el suyo." type="number" min="0" max="100" step="0.01" required />

        <flux:select wire:model="timezone" label="Zona horaria" description="Para las fechas y horas que se muestran, también las anteriores.">
            @foreach (DateTimeZone::listIdentifiers() as $zone)
                <flux:select.option :value="$zone">{{ str_replace(['_', '/'], [' ', ' / '], $zone) }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="paper" label="Papel de los comprobantes en PDF">
            <flux:select.option value="letter">Carta</flux:select.option>
            <flux:select.option value="a4">A4</flux:select.option>
        </flux:select>

        <flux:input wire:model="low_stock" label="Aviso de reposición" description="El panel avisa de los artículos con estas unidades o menos." type="number" min="0" max="100000" step="1" required />

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
        </div>
    </form>
</section>
