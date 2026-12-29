<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ReceiptNumber
{
    /**
     * Siguiente número de ese comprobante en esta caja. Debe llamarse dentro de una
     * transacción y al final: hasta que termine, las demás esperan, y si falla no se gasta.
     *
     * @return array{branch: int, terminal: int, number: int}
     */
    public static function next(string $type): array
    {
        $place = ['branch' => (int) config('sisventas.branch'), 'terminal' => (int) config('sisventas.terminal')];
        $sequence = DB::table('receipt_sequences')->where(['receipt_type' => $type, ...$place]);

        // Sumar antes de leer bloquea la fila: dos ventas a la vez nunca reciben el mismo número.
        if ($sequence->clone()->increment('last_number') === 0) {
            DB::table('receipt_sequences')->insert(['receipt_type' => $type, ...$place, 'last_number' => 1]);
        }

        return [...$place, 'number' => (int) $sequence->value('last_number')];
    }
}
