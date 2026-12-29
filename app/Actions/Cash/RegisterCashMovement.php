<?php

namespace App\Actions\Cash;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterCashMovement
{
    /**
     * Anota efectivo que entra o, con $out, sale de la caja sin ser de una venta.
     *
     * @param  numeric-string  $amount  Siempre en positivo.
     */
    public function handle(User $user, string $amount, string $reason, bool $out): CashMovement
    {
        return DB::transaction(function () use ($user, $amount, $reason, $out): CashMovement {
            $session = CashSession::current('update')
                ?? throw ValidationException::withMessages(['cash' => 'La caja está cerrada.']);
            $available = $session->expected()[CashSession::CASH];

            if ($out && bccomp($amount, $available, 2) > 0) {
                throw ValidationException::withMessages(['amount' => "En la caja solo debería haber {$available}."]);
            }

            return $session->movements()->create([
                'user_id' => $user->id,
                'amount' => $out ? bcmul($amount, '-1', 2) : $amount,
                'reason' => $reason,
                'created_at' => now(),
            ]);
        }, attempts: 3);
    }

    /**
     * Anota el movimiento contrario, si la caja sigue abierta.
     */
    public function reverse(User $user, CashMovement $movement): void
    {
        DB::transaction(function () use ($user, $movement): void {
            $place = $movement->session->open_place;
            // Por el mismo índice que los cobros y el cierre, para no bloquearse entre sí.
            $session = $place === null ? null : CashSession::query()->where('open_place', $place)->lockForUpdate()->first();

            if ($session?->id === $movement->cash_session_id) {
                $session->movements()->create([
                    'user_id' => $user->id,
                    'amount' => bcmul($movement->amount, '-1', 2),
                    'reason' => Str::limit("Anulado. {$movement->reason}", 177),
                    'created_at' => now(),
                ]);
            }
        }, attempts: 3);
    }
}
