<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Se crea y se anula con las acciones de App\Actions\Purchases, que mueven el stock.
 *
 * @property int $id
 * @property int $supplier_id
 * @property int $user_id
 * @property string $receipt_type
 * @property string|null $receipt_number
 * @property CarbonImmutable $purchased_on
 * @property numeric-string $tax_rate
 * @property numeric-string $subtotal
 * @property numeric-string $tax
 * @property numeric-string $total
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable $created_at
 */
#[Unguarded]
class Purchase extends Model
{
    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<PurchaseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Comprobante listo para mostrar, por ejemplo "Factura F-001".
     */
    public function receiptLabel(): string
    {
        /** @var array<string, string> $types */
        $types = config('sisventas.receipt_types');

        return trim(($types[$this->receipt_type] ?? $this->receipt_type).' '.$this->receipt_number);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchased_on' => 'date',
            'tax_rate' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }
}
