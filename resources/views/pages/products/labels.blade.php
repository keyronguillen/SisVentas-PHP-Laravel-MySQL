<?php

use App\Concerns\SelectsProducts;
use App\Enums\LabelFormat;
use App\Enums\Permission;
use App\Models\Product;
use App\Support\Money;
use App\Support\Pdf;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Title('Etiquetas')] class extends Component {
    use SelectsProducts;

    public const MAX_LABELS = 300;

    public string $format = LabelFormat::Letter->value;
    public bool $withPrice = true;

    /** @var list<array{product_id: int, quantity: string}> */
    public array $items = [];

    public function boot(): void
    {
        $this->authorize(Permission::ManageCatalog->value);
    }

    #[Computed]
    public function totals(): int
    {
        return array_sum(array_map(fn (array $item): int => $this->quantity($item), $this->items));
    }

    public function updatedFormat(): void
    {
        $this->resetValidation();
    }

    public function download(): StreamedResponse
    {
        $this->validate([
            'format' => ['required', Rule::enum(LabelFormat::class)],
            'items' => ['required', 'array', 'list', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists(Product::class, 'id')],
            'items.*.quantity' => ['required', 'integer', 'between:1,'.self::MAX_LABELS],
        ], ['items.required' => 'Añade al menos un artículo.']);

        if ($this->totals > self::MAX_LABELS) {
            throw ValidationException::withMessages(['items' => 'Puedes generar hasta '.self::MAX_LABELS.' etiquetas a la vez.']);
        }

        $format = LabelFormat::from($this->format);
        $labels = $errors = [];

        foreach ($this->items as $index => $item) {
            $product = $this->products->get($item['product_id']);
            $barcode = $format->barcode($product->code);

            if ($barcode === null) {
                $errors["items.{$index}.product_id"] = 'Este código no se puede imprimir legible en esta etiqueta: es demasiado largo o tiene acentos.';

                continue;
            }

            $label = [...$barcode, 'name' => $product->name, 'code' => $product->code, 'price' => $this->withPrice ? $this->finalPrice($product) : null];
            array_push($labels, ...array_fill(0, (int) $item['quantity'], $label));
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $layout = $format->layout();
        $pdf = Pdf::render('products.labels-pdf', compact('labels', 'layout'), $layout['paper']);

        return response()->streamDownload(fn () => print($pdf), 'etiquetas.pdf', ['Content-Type' => 'application/pdf']);
    }

    /**
     * El cliente ve en la etiqueta lo que pagará, con el impuesto incluido.
     */
    public function finalPrice(Product $product): string
    {
        return Money::format(Money::totals([['quantity' => 1, 'price' => $product->price]], (string) config('sisventas.tax_rate'))['total']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function newLine(Product $product): array
    {
        return [];
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header title="Etiquetas" subtitle="Códigos de barras en PDF, listos para imprimir">
        <flux:button variant="ghost" icon="arrow-left" :href="route('products.index')" wire:navigate>Artículos</flux:button>
    </x-page-header>

    <form wire:submit="download" class="space-y-6">
        <flux:select wire:model.live="format" label="Papel" class="max-w-lg">
            @foreach (LabelFormat::cases() as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:checkbox wire:model.live="withPrice" label="Incluir el precio, con impuesto" />

        <x-product-search :search="$productSearch" :matches="$this->matches" />

        <flux:error name="items" :nested="false" />

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Código</flux:table.column>
                <flux:table.column>Artículo</flux:table.column>
                <flux:table.column align="end">Precio final</flux:table.column>
                <flux:table.column>Etiquetas</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">Quitar</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($items as $index => $item)
                    @php($product = $this->products->get($item['product_id']))
                    <flux:table.row :key="'item-'.$item['product_id']">
                        <flux:table.cell class="font-mono">{{ $product?->code }}</flux:table.cell>
                        <flux:table.cell variant="strong" class="whitespace-normal">
                            {{ $product?->name }}
                            <flux:error :name="'items.'.$index.'.product_id'" />
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ $product === null ? '' : $this->finalPrice($product) }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:input wire:model.live.debounce.400ms="items.{{ $index }}.quantity" type="number" min="1" :max="$this::MAX_LABELS" step="1" size="sm" class="min-w-20" :aria-label="'Etiquetas de '.$product?->name" required />
                            <flux:error :name="'items.'.$index.'.quantity'" />
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeItem({{ $index }})" :aria-label="'Quitar '.$product?->name" />
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="text-center">Añade los artículos que quieres etiquetar.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <div class="flex flex-wrap items-center justify-end gap-4">
            <flux:text>Imprime el PDF al 100 %, sin «ajustar a la página».</flux:text>
            <flux:button type="submit" variant="primary" icon="arrow-down-tray">Descargar {{ $this->totals }} {{ $this->totals === 1 ? 'etiqueta' : 'etiquetas' }}</flux:button>
        </div>
    </form>
</section>
