<?php

namespace App\Models;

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
 * @property bool $is_active
 * @property-read ProductPhoto|null $photo
 */
#[Fillable(['category_id', 'code', 'name', 'description', 'price'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['stock' => 0, 'is_active' => true];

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
