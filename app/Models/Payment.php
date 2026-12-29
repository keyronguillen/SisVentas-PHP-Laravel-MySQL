<?php

namespace App\Models;

use App\Support\Fiscal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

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
 * @property numeric-string|null $received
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

    /**
     * Vuelto entregado, o nulo si no se anotó con cuánto pagó.
     *
     * @return numeric-string|null
     */
    public function change(): ?string
    {
        return $this->received === null ? null : bcsub($this->received, $this->amount, 2);
    }

    /**
     * Vuelto de unos importes escritos a mano: negativo si no alcanza y nulo si alguno no es válido.
     *
     * @return numeric-string|null
     */
    public static function changeOf(string $amount, string $received): ?string
    {
        foreach ([$amount, $received] as $value) {
            if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) !== 1) {
                return null;
            }
        }

        /** @var numeric-string $amount */
        /** @var numeric-string $received */
        return bcsub($received, $amount, 2);
    }

    /**
     * Comprueba que lo entregado alcance. Solo tiene sentido en efectivo: en lo demás se ignora.
     *
     * @param  numeric-string  $amount
     * @param  numeric-string|null  $received
     * @return numeric-string|null
     */
    public static function checkReceived(string $method, string $amount, ?string $received, string $field): ?string
    {
        if ($method !== CashSession::CASH || $received === null) {
            return null;
        }

        if (bccomp($received, $amount, 2) < 0) {
            throw ValidationException::withMessages([$field => 'No alcanza: faltan '.bcsub($amount, $received, 2).'.']);
        }

        return $received;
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
        return ['amount' => 'decimal:2', 'balance' => 'decimal:2', 'received' => 'decimal:2', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
