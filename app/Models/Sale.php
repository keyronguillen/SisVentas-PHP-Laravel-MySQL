<?php

namespace App\Models;

use App\Support\Fiscal;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Se crea y se anula con las acciones de App\Actions\Sales, que mueven el stock.
 *
 * @property int $id
 * @property int|null $customer_id
 * @property int $user_id
 * @property string $receipt_type
 * @property int|null $branch
 * @property int|null $terminal
 * @property int|null $number
 * @property string|null $payment_method
 * @property string|null $payment_detail
 * @property numeric-string $subtotal
 * @property numeric-string $tax
 * @property numeric-string $total
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable $created_at
 */
#[Unguarded]
class Sale extends Model
{
    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function customerName(): string
    {
        return $this->customer->name ?? 'Cliente general';
    }

    public function receiptLabel(): string
    {
        /** @var array<string, string> $types */
        $types = config('sisventas.receipt_types');

        return trim(($types[$this->receipt_type] ?? $this->receipt_type).' '.$this->receiptNumber());
    }

    /**
     * Sucursal, caja y número, por ejemplo "001-00001-0000000012". Las ventas anteriores a
     * la numeración no lo tienen.
     */
    public function receiptNumber(): ?string
    {
        return $this->number === null ? null : sprintf('%03d-%05d-%010d', $this->branch, $this->terminal, $this->number);
    }

    public function paymentLabel(): string
    {
        return $this->payment_method === null ? 'Sin registrar' : Fiscal::label('payment_methods', $this->payment_method);
    }

    /**
     * Impuesto cobrado por cada porcentaje, de mayor a menor.
     *
     * @return list<array{rate: numeric-string, tax: numeric-string}>
     */
    public function taxes(): array
    {
        $lines = [];

        foreach ($this->items as $item) {
            $lines[] = ['base' => $item->total(), 'tax_rate' => $item->tax_rate, 'tax' => $item->tax];
        }

        return Money::sum($lines)['taxes'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch' => 'integer',
            'terminal' => 'integer',
            'number' => 'integer',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }
}
