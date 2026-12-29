<?php

namespace App\Concerns;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Líneas de artículos de una compra o una venta, con buscador apto para lector de códigos.
 *
 * El componente define $items, newLine() y totals().
 */
trait SelectsProducts
{
    public string $productSearch = '';

    /**
     * Línea que se añade al elegir un artículo.
     *
     * @return array<string, mixed>
     */
    abstract protected function newLine(Product $product): array;

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function matches(): Collection
    {
        $term = trim($this->productSearch);

        if ($term === '') {
            return new Collection;
        }

        return Product::query()
            ->with('photo')
            ->where('is_active', true)
            ->whereAny(['name', 'code'], 'like', '%'.addcslashes($term, '%_\\').'%')
            ->orderByRaw('code = ? desc', [$term])
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    /**
     * Artículos de las líneas, por id.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return Product::query()->with('photo')->findMany(array_column($this->items, 'product_id'))->keyBy('id');
    }

    /**
     * Intro en el buscador: añade el código exacto (lector) o el único resultado.
     */
    public function addFromSearch(): void
    {
        $term = trim($this->productSearch);
        $product = $this->matches->first(fn (Product $product): bool => strcasecmp($product->code, $term) === 0)
            ?? ($this->matches->count() === 1 ? $this->matches->first() : null);

        if ($product !== null) {
            $this->addProduct($product->id);
        }
    }

    public function addProduct(int $id): void
    {
        $product = Product::query()->where('is_active', true)->findOrFail($id);
        $index = array_search($product->id, array_column($this->items, 'product_id'), true);

        if ($index === false) {
            $this->items[] = ['product_id' => $product->id, 'quantity' => '1', ...$this->newLine($product)];
        } else {
            $this->items[$index]['quantity'] = (string) ($this->quantity($this->items[$index]) + 1);
        }

        $this->productSearch = '';
        $this->resetValidation('items');
        unset($this->matches, $this->products, $this->totals);
    }

    /**
     * Al corregir un campo de una línea, su error deja de mostrarse.
     */
    public function updatedItems(mixed $value, ?string $key = null): void
    {
        if ($key !== null) {
            $this->resetValidation("items.{$key}");
        }
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->resetValidation();
        unset($this->products, $this->totals);
    }

    /**
     * Cantidad escrita, o cero mientras no sea válida.
     *
     * @param  array<string, mixed>  $item
     */
    protected function quantity(array $item): int
    {
        return (int) filter_var($item['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
    }

    /**
     * Importe escrito, o cero mientras no sea válido.
     */
    protected function amount(mixed $value): string
    {
        return is_scalar($value) && preg_match('/^\d{1,8}(\.\d{1,2})?$/', (string) $value) === 1 ? (string) $value : '0';
    }
}
