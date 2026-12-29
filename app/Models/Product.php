<?php

namespace App\Models;

use App\Support\Fiscal;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * El stock no es asignable en masa: solo lo modifican las compras y las ventas.
 *
 * @property int $id
 * @property int $category_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string $price
 * @property int $stock
 * @property string $unit
 * @property string|null $fiscal_code
 * @property numeric-string|null $tax_rate
 * @property string|null $tax_code
 * @property bool $is_active
 * @property-read ProductPhoto|null $photo
 */
#[Fillable(['category_id', 'code', 'name', 'description', 'price', 'unit', 'fiscal_code', 'tax_rate', 'tax_code'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['stock' => 0, 'is_active' => true, 'unit' => 'unit'];

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Sin la imagen: para mostrarla basta su dirección.
     *
     * @return HasOne<ProductPhoto, $this>
     */
    public function photo(): HasOne
    {
        return $this->hasOne(ProductPhoto::class)->select(['product_id', 'hash']);
    }

    /**
     * Impuesto con el que se vende: el propio o el general de Ajustes.
     *
     * @return numeric-string
     */
    public function effectiveTaxRate(): string
    {
        /** @var numeric-string */
        return $this->tax_rate ?? (string) config('sisventas.tax_rate');
    }

    /**
     * Código de la tarifa en el país actual, si se puede saber.
     */
    public function effectiveTaxCode(): ?string
    {
        return $this->tax_code !== null && isset(Fiscal::taxes()[$this->tax_code]) ? $this->tax_code : Fiscal::taxCode($this->effectiveTaxRate());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
