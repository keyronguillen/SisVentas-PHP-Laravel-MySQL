<?php

use App\Concerns\SearchesRecords;
use App\Enums\Permission;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPhoto;
use App\Support\Fiscal;
use App\Support\Money;
use App\Support\Photo;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Artículos')] class extends Component {
    use SearchesRecords, WithFileUploads;

    #[Url(as: 'categoria', except: '')]
    public string $categoryFilter = '';

    #[Locked]
    public ?int $productId = null;

    public string $category_id = '';
    public string $code = '';
    public string $name = '';
    public string $description = '';
    public string $price = '';
    public string $unit = 'unit';
    public string $fiscal_code = '';

    /** Código de tarifa si el país tiene lista, y si no, porcentaje. Vacío es el impuesto general. */
    public string $tax = '';

    /** Foto recién elegida, todavía sin guardar. */
    public ?TemporaryUploadedFile $photo = null;
    public bool $removePhoto = false;

    #[Locked]
    public string $currentPhoto = '';

    public function boot(): void
    {
        $this->authorize(Permission::ManageCatalog->value);
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        return Product::query()
            ->with(['category', 'photo'])
            ->whereAny(['name', 'code'], 'like', $this->searchPattern())
            ->when($this->categoryFilter !== '', fn ($query) => $query->where('category_id', $this->categoryFilter))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10);
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('product-form')->show();
    }

    public function edit(int $id): void
    {
        $product = Product::findOrFail($id);

        $this->resetForm();
        $this->productId = $product->id;
        $this->category_id = (string) $product->category_id;
        $this->code = $product->code;
        $this->name = $product->name;
        $this->description = $product->description ?? '';
        $this->price = $product->price;
        $this->unit = $product->unit;
        $this->fiscal_code = $product->fiscal_code ?? '';
        $this->tax = match (true) {
            $product->tax_rate === null => '',
            // Con un porcentaje que no corresponde a una sola tarifa, hay que elegirla.
            Fiscal::taxes() !== [] => $product->effectiveTaxCode() ?? '?',
            default => $product->tax_rate,
        };
        $this->currentPhoto = $product->photo?->url() ?? '';

        Flux::modal('product-form')->show();
    }

    public function save(): void
    {
        $this->trimFields('code', 'name', 'description', 'price', 'fiscal_code', 'tax');

        $product = $this->productId === null ? new Product : Product::findOrFail($this->productId);

        $validated = $this->validate([
            // Una categoría inactiva solo vale si el artículo ya la tenía.
            'category_id' => ['required', Rule::exists(Category::class, 'id')->where(
                fn ($query) => $query->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $product->category_id)),
            )],
            'code' => ['required', 'string', 'ascii', 'max:50', Rule::unique(Product::class)->ignore($this->productId)],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['string', 'max:500'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'unit' => ['required', Rule::in(array_keys(config('sisventas.units')))],
            'fiscal_code' => ['string', 'max:20', Fiscal::fiscalCodeRule()],
            'tax' => ['nullable', ...(Fiscal::taxes() === [] ? ['numeric', 'decimal:0,2', 'between:0,100'] : [Rule::in(array_keys(Fiscal::taxes()))])],
            'photo' => ['nullable', 'file', 'mimes:jpg,png,webp', 'max:2048', 'dimensions:max_width=2000,max_height=2000'],
        ], ['code.ascii' => 'El código no puede llevar acentos ni eñes: los lectores no los admiten.']);

        unset($validated['photo'], $validated['tax']);
        $validated['fiscal_code'] = $this->fiscal_code ?: null;
        $validated['tax_code'] = $this->tax !== '' && Fiscal::taxes() !== [] ? $this->tax : null;
        $validated['tax_rate'] = $this->tax === '' ? null : (Fiscal::taxes()[$this->tax][1] ?? $this->tax);
        $photo = $this->photo === null ? null : (Photo::toWebp($this->photo->get())
            ?? throw ValidationException::withMessages(['photo' => 'No se puede leer esa imagen. Prueba con otra.']));

        DB::transaction(function () use ($product, $validated, $photo): void {
            $product->fill([...$validated, 'description' => $this->description ?: null])->save();

            if ($photo !== null) {
                ProductPhoto::updateOrCreate(['product_id' => $product->id], ['hash' => substr(hash('sha256', $photo), 0, 16), 'data' => $photo]);
            } elseif ($this->removePhoto) {
                ProductPhoto::whereKey($product->id)->delete();
            }
        });
        $this->photo?->delete();

        Flux::modal('product-form')->close();
        Flux::toast(variant: 'success', text: 'Artículo guardado.');
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->is_active = ! $product->is_active;
        $product->save();

        Flux::toast(variant: 'success', text: $product->is_active ? 'Artículo activado.' : 'Artículo desactivado.');
    }

    private function resetForm(): void
    {
        $this->reset('productId', 'category_id', 'code', 'name', 'description', 'price', 'unit', 'fiscal_code', 'tax', 'photo', 'removePhoto', 'currentPhoto');
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Artículos" subtitle="Productos que compras y vendes">
        <div class="flex flex-wrap gap-2">
            <flux:button icon="qr-code" :href="route('products.labels')" wire:navigate>Etiquetas</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create" :disabled="$this->categories->where('is_active', true)->isEmpty()">Nuevo artículo</flux:button>
        </div>
    </x-page-header>

    @if ($this->categories->where('is_active', true)->isEmpty())
        <flux:callout icon="information-circle">
            <flux:callout.text>
                Para añadir artículos necesitas al menos una categoría activa.
                <flux:callout.link :href="route('categories.index')" wire:navigate>Ir a Categorías</flux:callout.link>
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="flex flex-wrap gap-4">
        <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" placeholder="Buscar por nombre o código" aria-label="Buscar artículos" class="max-w-sm" />
        <flux:select wire:model.live="categoryFilter" aria-label="Filtrar por categoría" class="max-w-xs">
            <flux:select.option value="">Todas las categorías</flux:select.option>
            @foreach ($this->categories as $category)
                <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->products">
        <flux:table.columns>
            <flux:table.column>Artículo</flux:table.column>
            <flux:table.column>Categoría</flux:table.column>
            <flux:table.column align="end">Precio</flux:table.column>
            <flux:table.column align="end">Stock</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->products as $product)
                <flux:table.row :key="$product->id">
                    <flux:table.cell variant="strong">
                        <div class="flex items-center gap-3">
                            <x-product-photo :product="$product" />
                            <div>
                                {{ $product->name }}
                                <div class="font-mono text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $product->code }}</div>
                            </div>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $product->category->name }}</flux:table.cell>
                    <flux:table.cell align="end">{{ Money::format($product->price) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $product->stock }}</flux:table.cell>
                    <flux:table.cell><x-status-badge :active="$product->is_active" /></flux:table.cell>
                    <flux:table.cell align="end"><x-row-actions :record="$product" :name="$product->name" /></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center">
                        {{ $search === '' && $categoryFilter === '' ? 'Todavía no hay artículos.' : 'Ningún artículo coincide con la búsqueda.' }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="product-form" class="w-full max-w-lg">
        <form wire:submit="save" x-data="photoForm" class="space-y-6">
            <flux:heading size="lg">{{ $productId === null ? 'Nuevo artículo' : 'Editar artículo' }}</flux:heading>
            <flux:input wire:model="code" label="Código" description="Puedes escribirlo o leerlo con un lector de código de barras." maxlength="50" required autocomplete="off" />
            <flux:input wire:model="name" label="Nombre" maxlength="100" required autocomplete="off" />
            <flux:select wire:model="category_id" label="Categoría" required>
                <flux:select.option value="">Elige una categoría</flux:select.option>
                @foreach ($this->categories as $category)
                    @if ($category->is_active || (string) $category->id === $category_id)
                        <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
                    @endif
                @endforeach
            </flux:select>
            <flux:input wire:model="price" :label="'Precio de venta ('.config('sisventas.currency').')'" type="number" min="0" step="0.01" required />
            <div class="grid gap-6 sm:grid-cols-2">
                @if (Fiscal::taxes() === [])
                    <flux:input wire:model="tax" label="Impuesto (%)" type="number" min="0" max="100" step="0.01" :placeholder="'General: '.Money::rate(config('sisventas.tax_rate'))" />
                @else
                    <flux:select wire:model="tax" label="Impuesto">
                        <flux:select.option value="">General de Ajustes ({{ Money::rate(config('sisventas.tax_rate')) }} %)</flux:select.option>
                        @if ($tax === '?')
                            <flux:select.option value="?">Elige la tarifa</flux:select.option>
                        @endif
                        @foreach (Fiscal::taxes() as $key => [$label])
                            <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:select wire:model="unit" label="Unidad de medida" required>
                    @foreach (config('sisventas.units') as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input wire:model="fiscal_code" :label="Fiscal::fiscalCodeLabel()" description="Opcional por ahora. Lo pide la factura electrónica de cada país." maxlength="20" autocomplete="off" />
            <x-photo-field />
            <flux:textarea wire:model="description" label="Descripción" maxlength="500" rows="3" />
            <x-form-buttons x-bind:disabled="busy" />
        </form>
    </flux:modal>
</section>
