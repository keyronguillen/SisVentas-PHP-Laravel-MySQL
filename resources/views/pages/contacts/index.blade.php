<?php

use App\Concerns\SearchesRecords;
use App\Enums\ContactType;
use App\Models\Contact;
use App\Support\Fiscal;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use SearchesRecords;

    #[Locked]
    public ContactType $type;

    #[Locked]
    public ?int $contactId = null;

    public string $name = '';
    public string $document_type = '';
    public string $document_number = '';
    public string $phone = '';
    public string $email = '';
    public string $address = '';
    public string $economic_activity = '';

    public function mount(string $contactType): void
    {
        $this->type = ContactType::from($contactType);
    }

    /**
     * Se ejecuta en cada petición, cuando ya se conoce el tipo.
     */
    public function booted(): void
    {
        $this->authorize($this->type->permission()->value);
    }

    /**
     * @return LengthAwarePaginator<int, Contact>
     */
    #[Computed]
    public function contacts(): LengthAwarePaginator
    {
        return $this->type->model()::query()
            ->whereAny(['name', 'document_number', 'email', 'phone'], 'like', $this->searchPattern())
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10);
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('contact-form')->show();
    }

    public function edit(int $id): void
    {
        $contact = $this->type->model()::findOrFail($id);

        $this->resetForm();
        $this->contactId = $contact->id;

        foreach ($this->fields() as $field) {
            $this->{$field} = $contact->{$field} ?? '';
        }

        Flux::modal('contact-form')->show();
    }

    public function save(): void
    {
        $this->trimFields(...$this->fields());
        $this->email = Str::lower($this->email);

        $this->document_number = Fiscal::cleanDocument($this->document_number);

        $model = $this->type->model();
        $contact = $this->contactId === null ? new $model : $model::findOrFail($this->contactId);
        // Un documento guardado antes de elegir el país no impide corregir otros datos.
        $sameDocument = $contact->document_type === $this->document_type && $contact->document_number !== null
            && Fiscal::cleanDocument($contact->document_number) === $this->document_number;

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'document_type' => ['required_with:document_number', Rule::in([...array_keys(Fiscal::documentTypes()), ...($sameDocument ? [$this->document_type] : [])])],
            'document_number' => [
                'required_with:document_type', 'string', 'max:30',
                Rule::unique($model)->where('document_type', $this->document_type)->ignore($this->contactId),
                ...($sameDocument ? [] : [Fiscal::documentRule($this->document_type)]),
            ],
            'phone' => ['string', 'max:30'],
            'email' => ['email', 'max:255'],
            'address' => ['string', 'max:255'],
            'economic_activity' => ['string', 'max:10', Fiscal::rule('economic_activity')],
        ]);

        $contact->fill(array_map(fn (string $value) => $value === '' ? null : $value, $this->only($this->fields())))->save();

        Flux::modal('contact-form')->close();
        Flux::toast(variant: 'success', text: Str::ucfirst($this->type->singular()).' guardado.');
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $contact = $this->type->model()::findOrFail($id);
        $contact->is_active = ! $contact->is_active;
        $contact->save();

        Flux::toast(variant: 'success', text: Str::ucfirst($this->type->singular()).($contact->is_active ? ' activado.' : ' desactivado.'));
    }

    public function render()
    {
        return $this->view()->title(Str::ucfirst($this->type->plural()));
    }

    /**
     * @return list<string>
     */
    private function fields(): array
    {
        return ['name', 'document_type', 'document_number', 'phone', 'email', 'address', ...($this->type === ContactType::Customer ? ['economic_activity'] : [])];
    }

    private function resetForm(): void
    {
        $this->reset('contactId', ...$this->fields());
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header
        :title="Str::ucfirst($type->plural())"
        :subtitle="$type === ContactType::Customer ? 'Personas y empresas a las que vendes' : 'Personas y empresas a las que compras'"
    >
        <flux:button variant="primary" icon="plus" wire:click="create">Nuevo {{ $type->singular() }}</flux:button>
    </x-page-header>

    <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" placeholder="Buscar por nombre, documento, correo o teléfono" :aria-label="'Buscar '.$type->plural()" class="max-w-md" />

    <flux:table :paginate="$this->contacts">
        <flux:table.columns>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Documento</flux:table.column>
            <flux:table.column>Teléfono</flux:table.column>
            <flux:table.column>Correo</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->contacts as $contact)
                <flux:table.row :key="$contact->id">
                    <flux:table.cell variant="strong">{{ $contact->name }}</flux:table.cell>
                    <flux:table.cell>{{ $contact->documentLabel() }}</flux:table.cell>
                    <flux:table.cell>{{ $contact->phone ?? '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $contact->email ?? '—' }}</flux:table.cell>
                    <flux:table.cell><x-status-badge :active="$contact->is_active" /></flux:table.cell>
                    <flux:table.cell align="end"><x-row-actions :record="$contact" :name="$contact->name" /></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center">
                        {{ $search === '' ? 'Todavía no hay '.$type->plural().'.' : 'Ningún '.$type->singular().' coincide con la búsqueda.' }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="contact-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $contactId === null ? 'Nuevo' : 'Editar' }} {{ $type->singular() }}</flux:heading>
            <flux:input wire:model="name" label="Nombre o razón social" maxlength="100" required autocomplete="off" />
            <div class="grid gap-6 sm:grid-cols-2">
                <flux:select wire:model="document_type" label="Tipo de documento">
                    <flux:select.option value="">Sin documento</flux:select.option>
                    @foreach (Fiscal::documentTypes() as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                    @if ($document_type !== '' && ! isset(Fiscal::documentTypes()[$document_type]))
                        <flux:select.option :value="$document_type">{{ Fiscal::label('document_types', $document_type) }}</flux:select.option>
                    @endif
                </flux:select>
                <flux:input wire:model="document_number" label="Número de documento" maxlength="30" autocomplete="off" />
                <flux:input wire:model="phone" label="Teléfono" type="tel" maxlength="30" autocomplete="off" />
                <flux:input wire:model="email" label="Correo electrónico" type="email" autocomplete="off" />
            </div>
            <flux:input wire:model="address" label="Dirección" maxlength="255" autocomplete="off" />
            @if ($type === ContactType::Customer)
                <flux:input wire:model="economic_activity" label="Código de actividad económica" description="Opcional. Lo piden los clientes que usan la factura como gasto." maxlength="10" autocomplete="off" />
            @endif
            <x-form-buttons />
        </form>
    </flux:modal>
</section>
