<?php

namespace App\Actions\Cash;

use App\Models\CashSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloseCash
{
    /**
     * Compara lo contado con lo que debía haber y cierra la caja. No se puede reabrir.
     *
     * @param  array<string, numeric-string>  $counted  Por forma de pago.
     */
    public function handle(User $user, CashSession $session, array $counted, ?string $note): CashSession
    {
        return DB::transaction(function () use ($user, $session, $counted, $note): CashSession {
            // Espera a los cobros en curso; los siguientes ya la encontrarán cerrada. Se busca por el
            // mismo índice que ellos: por id, MySQL reservaría en otro orden y se bloquearían entre sí.
            $locked = CashSession::query()->where('open_place', $session->open_place)->whereNotNull('open_place')->lockForUpdate()->first();

            if ($locked === null || $locked->id !== $session->id) {
                throw ValidationException::withMessages(['cash' => 'Esta caja ya estaba cerrada.']);
            }

            $expected = $locked->expected();
            $missing = array_diff_key($expected, $counted);

            if ($missing !== []) {
                throw ValidationException::withMessages(array_fill_keys(
                    array_map(fn (string $method): string => "counted.{$method}", array_keys($missing)),
                    'Escribe lo que contaste, aunque sea 0.',
                ));
            }

            $counts = [];

            foreach ($expected as $method => $amount) {
                $counts[] = ['method' => $method, 'expected' => $amount, 'counted' => $counted[$method]];
            }

            $locked->counts()->createMany($counts);

            if ($note === null && ! $locked->isBalanced()) {
                // Deshace también el arqueo recién guardado.
                throw ValidationException::withMessages(['note' => 'No cuadra. Revisa lo contado o explica la diferencia.']);
            }

            $locked->update(['open_place' => null, 'closed_at' => now(), 'closed_by' => $user->id, 'note' => $note]);

            return $locked;
        }, attempts: 3);
    }
}
