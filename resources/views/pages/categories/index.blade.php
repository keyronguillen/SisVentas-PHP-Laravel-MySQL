<?php

use App\Concerns\SearchesRecords;
use App\Enums\Permission;
use App\Models\Category;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Categorías')] class extends Component {
    use SearchesRecords;

    #[Locked]
    public ?int $categoryId = null;

    public string $name = '';
    public string $description = '';

    public function boot(): void
    {
        $this->authorize(Permission::ManageCatalog->value);
    }

    /**
     * @return LengthAwarePaginator<int, Category>
     */
    #[Computed]
    public function categories(): LengthAwarePaginator
    {
        return Category::query()
            ->withCount('products')
            ->where('name', 'like', $this->searchPattern())
            ->orderBy('name')
            ->paginate(10);
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('category-form')->show();
    }

    public function edit(int $id): void
    {
        $category = Category::findOrFail($id);

        $this->resetForm();
        $this->categoryId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description ?? '';

        Flux::modal('category-form')->show();
    }

    public function save(): void
    {
        $this->trimFields('name', 'description');

        $this->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique(Category::class)->ignore($this->categoryId)],
            'description' => ['string', 'max:255'],
        ]);

        $category = $this->categoryId === null ? new Category : Category::findOrFail($this->categoryId);
        $category->fill(['name' => $this->name, 'description' => $this->description ?: null])->save();

        Flux::modal('category-form')->close();
        Flux::toast(variant: 'success', text: 'Categoría guardada.');
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $category = Category::findOrFail($id);
        $category->is_active = ! $category->is_active;
        $category->save();

        Flux::toast(variant: 'success', text: $category->is_active ? 'Categoría activada.' : 'Categoría desactivada.');
    }

    private function resetForm(): void
    {
        $this->reset('categoryId', 'name', 'description');
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Categorías" subtitle="Agrupan los artículos del almacén">
        <flux:button variant="primary" icon="plus" wire:click="create">Nueva categoría</flux:button>
    </x-page-header>

    <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" placeholder="Buscar por nombre" aria-label="Buscar categorías" class="max-w-sm" />

    <flux:table :paginate="$this->categories">
        <flux:table.columns>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Descripción</flux:table.column>
            <flux:table.column align="end">Artículos</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->categories as $category)
                <flux:table.row :key="$category->id">
                    <flux:table.cell variant="strong">{{ $category->name }}</flux:table.cell>
                    <flux:table.cell class="max-w-xs truncate">{{ $category->description ?? '—' }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $category->products_count }}</flux:table.cell>
                    <flux:table.cell><x-status-badge :active="$category->is_active" /></flux:table.cell>
                    <flux:table.cell align="end"><x-row-actions :record="$category" :name="$category->name" /></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center">
                        {{ $search === '' ? 'Todavía no hay categorías.' : 'Ninguna categoría coincide con la búsqueda.' }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="category-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $categoryId === null ? 'Nueva categoría' : 'Editar categoría' }}</flux:heading>
            <flux:input wire:model="name" label="Nombre" maxlength="50" required autocomplete="off" />
            <flux:textarea wire:model="description" label="Descripción" maxlength="255" rows="3" />
            <x-form-buttons />
        </form>
    </flux:modal>
</section>
