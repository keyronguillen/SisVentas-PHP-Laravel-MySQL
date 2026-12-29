<?php

namespace App\Models;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Turno de caja. Se abre, se mueve y se cierra con las acciones de App\Actions\Cash.
 *
 * @property int $id
 * @property int $branch
 * @property int $terminal
 * @property string|null $open_place
 * @property string $currency
 * @property int $user_id
 * @property numeric-string $opening_amount
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property string|null $note
 * @property User $user
 * @property User|null $closer
 * @property Collection<int, Payment> $payments
 * @property Collection<int, CashMovement> $movements
 * @property Collection<int, CashCount> $counts
 */
#[Unguarded]
class CashSession extends Model
{
    public $timestamps = false;

    /** Forma de pago que se cuenta en el cajón. */
    public const CASH = 'cash';

    /**
     * La caja abierta de esta sucursal y terminal. Con $lock, 'share' impide que se cierre
     * hasta que termine la transacción y 'update' reserva la caja entera.
     *
     * @param  'share'|'update'|null  $lock
     */
    public static function current(?string $lock = null): ?self
    {
        return self::query()
            ->where('open_place', self::place())
            ->when($lock === 'share', fn ($query) => $query->sharedLock())
            ->when($lock === 'update', fn ($query) => $query->lockForUpdate())
            ->first();
    }

    public static function place(): string
    {
        return (int) config('sisventas.branch').'-'.(int) config('sisventas.terminal');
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
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class)->orderBy('id');
    }

    /**
     * @return HasMany<CashCount, $this>
     */
    public function counts(): HasMany
    {
        return $this->hasMany(CashCount::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /**
     * Lo que debe haber de cada forma de pago, con el efectivo siempre primero. En una caja
     * cerrada es lo que se calculó al cerrarla, aunque después se anule algún pago.
     *
     * @return array<string, numeric-string>
     */
    public function expected(): array
    {
        if (! $this->isOpen()) {
            /** @var array<string, numeric-string> */
            return $this->counts->pluck('expected', 'method')->all();
        }

        $expected = [self::CASH => $this->opening_amount];

        foreach ($this->payments as $payment) {
            if (! $payment->isCancelled()) {
                $expected[$payment->method] = bcadd($expected[$payment->method] ?? '0', $payment->amount, 2);
            }
        }

        foreach ($this->movements as $movement) {
            $expected[self::CASH] = bcadd($expected[self::CASH], $movement->amount, 2);
        }

        return $expected;
    }

    /**
     * Suma de las diferencias del arqueo: negativa si faltó dinero.
     *
     * @return numeric-string
     */
    public function difference(): string
    {
        $total = '0.00';

        foreach ($this->counts as $count) {
            $total = bcadd($total, $count->difference(), 2);
        }

        return $total;
    }

    /**
     * Falso si alguna forma de pago no cuadró, aunque unas compensen a otras.
     */
    public function isBalanced(): bool
    {
        return $this->counts->every(fn (CashCount $count): bool => bccomp($count->difference(), '0', 2) === 0);
    }

    public function money(string $amount): string
    {
        return Money::format($amount, $this->currency);
    }

    public static function date(CarbonImmutable $moment): string
    {
        return $moment->timezone(config()->string('sisventas.timezone'))->format('d/m/Y H:i');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['opening_amount' => 'decimal:2', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }
}
