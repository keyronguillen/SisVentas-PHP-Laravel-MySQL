<?php

namespace App\Models;

use App\Support\Fiscal;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * Arqueo de una forma de pago al cerrar la caja.
 *
 * @property int $id
 * @property int $cash_session_id
 * @property string $method
 * @property numeric-string $expected
 * @property numeric-string $counted
 */
#[Unguarded]
class CashCount extends Model
{
    public $timestamps = false;

    public function methodLabel(): string
    {
        return Fiscal::label('payment_methods', $this->method);
    }

    /**
     * Negativa si faltó dinero.
     *
     * @return numeric-string
     */
    public function difference(): string
    {
        return bcsub($this->counted, $this->expected, 2);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expected' => 'decimal:2', 'counted' => 'decimal:2'];
    }
}
