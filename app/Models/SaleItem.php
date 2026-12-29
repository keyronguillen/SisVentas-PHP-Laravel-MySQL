<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sale_id
 * @property int $product_id
 * @property int $quantity
 * @property numeric-string $unit_price
 * @property numeric-string $discount
 * @property numeric-string $tax_rate
 * @property string|null $tax_code
 * @property numeric-string $tax
 * @property int $returned
 * @property numeric-string $base_adjustment
 * @property numeric-string $tax_adjustment
 */
#[Unguarded]
class SaleItem extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Importe sin impuesto.
     *
     * @return numeric-string
     */
    public function total(): string
    {
        return Money::line($this->quantity, $this->unit_price, $this->discount);
    }

    /**
     * Unidades que no se han devuelto.
     */
    public function remainingQuantity(): int
    {
        return $this->quantity - $this->returned;
    }

    /**
     * Importe sin impuesto después de sus notas.
     *
     * @return numeric-string
     */
    public function remainingBase(): string
    {
        return bcadd($this->total(), $this->base_adjustment, 2);
    }

    /**
     * @return numeric-string
     */
    public function remainingTax(): string
    {
        return bcadd($this->tax, $this->tax_adjustment, 2);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'tax_rate' => 'decimal:2', 'tax' => 'decimal:2', 'returned' => 'integer', 'base_adjustment' => 'decimal:2', 'tax_adjustment' => 'decimal:2'];
    }
}
