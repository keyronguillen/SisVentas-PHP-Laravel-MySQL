<?php

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Concerns\SearchesRecords;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Usuarios')] class extends Component {
    use PasswordValidationRules, ProfileValidationRules, SearchesRecords;

    #[Locked]
    public ?int $userId = null;

    public string $name = '';
    public string $email = '';
    public string $role = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Se comprueba en cada petición, también en las acciones.
     */
    public function boot(): void
    {
        $this->authorize(Permission::ManageUsers->value);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->whereAny(['name', 'email'], 'like', $this->searchPattern())
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->role = Role::Seller->value;

        Flux::modal('user-form')->show();
    }

    public function edit(int $id): void
    {
        $user = User::findOrFail($id);

        $this->resetForm();
        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role->value;

        Flux::modal('user-form')->show();
    }

    public function save(): void
    {
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            ...$this->profileRules($this->userId),
            'role' => ['required', Rule::enum(Role::class)],
            // Al editar, dejarla vacía conserva la contraseña actual.
            'password' => $this->userId !== null && $this->password === '' ? [] : $this->passwordRules(),
        ]);

        $user = $this->userId === null ? new User : User::findOrFail($this->userId);
        $user->fill(['name' => $validated['name'], 'email' => $validated['email']]);

        if ($this->password !== '') {
            $user->password = $this->password;
        }

        // Nadie cambia su propio rol: así siempre queda un administrador.
        if (! $user->is(Auth::user())) {
            $user->role = Role::from($validated['role']);
        }

        $user->save();

        Flux::modal('user-form')->close();
        Flux::toast(variant: 'success', text: $this->userId === null ? 'Usuario creado.' : 'Usuario actualizado.');

        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $user = User::findOrFail($id);

        abort_if($user->is(Auth::user()), 403);

        $user->is_active = ! $user->is_active;
        $user->save();

        Flux::toast(variant: 'success', text: $user->is_active ? 'Usuario activado.' : 'Usuario desactivado.');
    }

    private function resetForm(): void
    {
        $this->reset('userId', 'name', 'email', 'role', 'password', 'password_confirmation');
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Usuarios" subtitle="Quién puede entrar al sistema y con qué rol">
        <flux:button variant="primary" icon="plus" wire:click="create">Nuevo usuario</flux:button>
    </x-page-header>

    <flux:input
        wire:model.live.debounce.300ms="search"
        type="search"
        icon="magnifying-glass"
        placeholder="Buscar por nombre o correo"
        aria-label="Buscar usuarios"
        class="max-w-sm"
    />

    <flux:table :paginate="$this->users">
        <flux:table.columns>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Correo</flux:table.column>
            <flux:table.column>Rol</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->users as $user)
                <flux:table.row :key="$user->id">
                    <flux:table.cell variant="strong">
                        {{ $user->name }}
                        @if ($user->is(auth()->user()))
                            <span class="font-normal text-zinc-500 dark:text-zinc-400">(tú)</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $user->email }}</flux:table.cell>
                    <flux:table.cell>{{ $user->role->label() }}</flux:table.cell>
                    <flux:table.cell>
                        <x-status-badge :active="$user->is_active" />
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <x-row-actions :record="$user" :name="$user->name" :can-toggle="! $user->is(auth()->user())" />
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center">Ningún usuario coincide con la búsqueda.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="user-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $userId === null ? 'Nuevo usuario' : 'Editar usuario' }}</flux:heading>

            <flux:input wire:model="name" label="Nombre" required autocomplete="off" />
            <flux:input wire:model="email" label="Correo electrónico" type="email" required autocomplete="off" />

            <flux:select
                wire:model="role"
                label="Rol"
                :disabled="$userId === auth()->id()"
                :description="$userId === auth()->id() ? 'No puedes cambiar tu propio rol.' : null"
            >
                @foreach (Role::cases() as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input
                wire:model="password"
                :label="$userId === null ? 'Contraseña' : 'Nueva contraseña'"
                :description="$userId === null ? null : 'Déjala vacía para conservar la actual.'"
                type="password"
                :required="$userId === null"
                autocomplete="new-password"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                label="Confirmar contraseña"
                type="password"
                autocomplete="new-password"
                viewable
            />

            <x-form-buttons />
        </form>
    </flux:modal>
</section>
