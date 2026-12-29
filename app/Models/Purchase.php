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
 * @property numeric-string $paid
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable $created_at
 * @property Supplier $supplier
 */
#[Unguarded]
class Purchase extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['paid' => '0.00'];

    /** Lo mismo que due(), para consultas. SQLite necesita el redondeo. */
    public const DUE = 'round(case when cancelled_at is null then total else 0 end - paid, 2)';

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

    /**
     * @return HasMany<PurchasePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class)->orderBy('paid_at')->orderBy('id');
    }

    /**
     * Lo que falta por pagar o, si es negativo, lo que el proveedor debe devolver.
     *
     * @return numeric-string
     */
    public function due(): string
    {
        return bcsub($this->isCancelled() ? '0' : $this->total, $this->paid, 2);
    }

    public function isCredit(): bool
    {
        return $this->due_on !== null;
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null
            && bccomp($this->due(), '0', 2) > 0
            && $this->due_on->toDateString() < now(config()->string('sisventas.timezone'))->toDateString();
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
            'paid' => 'decimal:2',
            'due_on' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }
}
