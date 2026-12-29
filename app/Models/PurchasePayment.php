<?php

namespace App\Models;

use App\Support\Fiscal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dinero pagado a un proveedor por una compra o, si es negativo, devuelto por él.
 * Se crea y se anula con las acciones de App\Actions\Purchases, que llevan la cuenta en la compra.
 *
 * @property int $id
 * @property int $purchase_id
 * @property int $user_id
 * @property int|null $cash_movement_id
 * @property string $method
 * @property string|null $detail
 * @property numeric-string $amount
 * @property CarbonImmutable $paid_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property Purchase $purchase
 * @property User $user
 * @property User|null $canceller
 * @property CashMovement|null $cashMovement
 */
#[Unguarded]
class PurchasePayment extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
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
     * @return BelongsTo<CashMovement, $this>
     */
    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class);
    }

    public function isRefund(): bool
    {
        return bccomp($this->amount, '0', 2) < 0;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function methodLabel(): string
    {
        return Fiscal::label('payment_methods', $this->method);
    }

    public function date(): string
    {
        return $this->paid_at->timezone(config()->string('sisventas.timezone'))->format('d/m/Y H:i');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
