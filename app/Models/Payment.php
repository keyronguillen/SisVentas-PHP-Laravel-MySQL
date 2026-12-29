<?php

namespace App\Models;

use App\Support\Fiscal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dinero recibido por una venta o, si es negativo, devuelto al cliente.
 * Se crea y se anula con las acciones de App\Actions\Sales, que llevan la cuenta en la venta.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $user_id
 * @property int|null $cash_session_id
 * @property string $method
 * @property string|null $detail
 * @property numeric-string $amount
 * @property numeric-string $balance
 * @property CarbonImmutable $paid_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property Sale $sale
 * @property User $user
 */
#[Unguarded]
class Payment extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
        return ['amount' => 'decimal:2', 'balance' => 'decimal:2', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
