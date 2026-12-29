<?php

use App\Enums\Permission;
use App\Models\Product;
use App\Support\BusinessSettings;
use App\Support\Fiscal;
use Flux\Flux;
use Illuminate\Support\Str;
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
    public string $country = '';
    public string $legal_name = '';
    public string $document_type = '';
    public string $document_number = '';
    public string $economic_activity = '';
    public string $postal_code = '';
    public string $address = '';
    public string $phone = '';
    public string $email = '';
    public string $branch = '';
    public string $terminal = '';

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

    /**
     * Lo que falta por rellenar para la futura factura electrónica del país guardado.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        if (! Fiscal::hasRules()) {
            return [];
        }

        $fields = [
            'legal_name' => 'nombre o razón social', 'document_number' => 'identificación', 'economic_activity' => 'actividad económica',
            'postal_code' => 'código postal', 'address' => 'dirección', 'email' => 'correo electrónico',
        ];
        $missing = array_values(array_filter($fields, fn (string $name): bool => config("sisventas.{$name}") === '', ARRAY_FILTER_USE_KEY));
        $products = Product::query()->where('is_active', true)->whereNull('fiscal_code')->count();

        return $products === 0 ? $missing : [...$missing, Fiscal::fiscalCodeLabel().' en '.$products.' '.($products === 1 ? 'artículo' : 'artículos')];
    }

    public function updatedCountry(): void
    {
        $this->resetValidation();
    }

    public function save(): void
    {
        foreach (['business_name', 'legal_name', 'economic_activity', 'postal_code', 'address', 'phone', 'email'] as $name) {
            $this->{$name} = trim($this->{$name});
        }

        $this->email = Str::lower($this->email);
        $this->document_number = Fiscal::cleanDocument($this->document_number, $this->country);

        BusinessSettings::save($this->validate([
            'business_name' => ['required', 'string', 'max:60'],
            'currency' => ['required', Rule::in(array_keys($this->currencies()))],
            'tax_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'timezone' => ['required', 'timezone:all'],
            'paper' => ['required', Rule::in(['letter', 'a4'])],
            'low_stock' => ['required', 'integer', 'between:0,100000'],
            'country' => ['nullable', Rule::in(array_keys(Fiscal::countries()))],
            'legal_name' => ['string', 'max:100'],
            'document_type' => ['required_with:document_number', Rule::in(array_keys(Fiscal::documentTypes($this->country)))],
            'document_number' => ['required_with:document_type', 'string', 'max:30', Fiscal::documentRule($this->document_type, $this->country)],
            'economic_activity' => ['string', 'max:10', Fiscal::rule('economic_activity', $this->country)],
            'postal_code' => ['string', 'max:10', Fiscal::rule('postal_code', $this->country)],
            'address' => ['string', 'min:5', 'max:250'],
            'phone' => ['string', 'max:30'],
            'email' => ['email', 'max:160'],
            'branch' => ['required', 'integer', 'between:1,999'],
            'terminal' => ['required', 'integer', 'between:1,99999'],
        ]));

        Flux::toast(variant: 'success', text: 'Ajustes guardados.');
    }
}; ?>

<section class="w-full max-w-2xl space-y-6">
    <x-page-header title="Ajustes" subtitle="Datos del negocio para todo el sistema" />

    @if ($this->missing() !== [])
        <flux:callout icon="information-circle" heading="Datos pendientes para la factura electrónica">
            <flux:callout.text>Falta: {{ implode(', ', $this->missing()) }}. Mientras tanto puedes vender con normalidad.</flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="business_name" label="Nombre del negocio" description="Aparece en los comprobantes." maxlength="60" required autocomplete="organization" />

        <flux:select wire:model="currency" label="Moneda" description="Cambiarla no convierte los importes ya guardados: solo cambia cómo se muestran.">
            @foreach ($this->currencies() as $code => $label)
                <flux:select.option :value="$code">{{ $code === $label ? $code : $label.' ('.$code.')' }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="tax_rate" label="Impuesto general (%)" description="Se suma al precio de venta de los artículos que no tengan otro. Las ventas ya registradas conservan el suyo." type="number" min="0" max="100" step="0.01" required />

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

        <flux:separator />

        <div>
            <flux:heading size="lg">Datos fiscales</flux:heading>
            <flux:text>Identifican al negocio en los comprobantes. Los comprobantes siguen siendo internos, sin validez fiscal.</flux:text>
        </div>

        <flux:select wire:model.live="country" label="País" description="Define los documentos, tarifas y formas de pago disponibles.">
            <flux:select.option value="">Otro país</flux:select.option>
            @foreach (Fiscal::countries() as $code => $label)
                <flux:select.option :value="$code">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="legal_name" label="Nombre o razón social" maxlength="100" autocomplete="off" />

        <div class="grid items-start gap-6 sm:grid-cols-2">
            <flux:select wire:model="document_type" label="Tipo de identificación" wire:key="document-type-{{ $country }}">
                <flux:select.option value="">Sin identificación</flux:select.option>
                @foreach (Fiscal::documentTypes($country) as $key => $label)
                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="document_number" label="Número de identificación" maxlength="30" autocomplete="off" />
            <flux:input wire:model="economic_activity" label="Código de actividad económica" maxlength="10" autocomplete="off" />
            <flux:input wire:model="postal_code" label="Código postal" maxlength="10" autocomplete="postal-code" />
            <flux:input wire:model="phone" label="Teléfono" type="tel" maxlength="30" autocomplete="tel" />
            <flux:input wire:model="email" label="Correo electrónico" type="email" maxlength="160" autocomplete="email" />
        </div>

        <flux:input wire:model="address" label="Dirección" maxlength="250" autocomplete="street-address" />

        <div class="grid items-start gap-6 sm:grid-cols-2">
            <flux:input wire:model="branch" label="Sucursal" type="number" min="1" max="999" step="1" required />
            <flux:input wire:model="terminal" label="Caja" type="number" min="1" max="99999" step="1" required />
        </div>
        <flux:text>Con la sucursal y la caja se numeran los comprobantes: 001-00001-0000000001. Si las cambias, la numeración nueva empieza en 1.</flux:text>

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
        </div>
    </form>
</section>
