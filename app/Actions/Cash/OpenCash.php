<?php

namespace App\Actions\Cash;

use App\Models\CashSession;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class OpenCash
{
    /**
     * @param  numeric-string  $amount  Efectivo con el que se empieza.
     */
    public function handle(User $user, string $amount): CashSession
    {
        try {
            return CashSession::create([
                'branch' => (int) config('sisventas.branch'),
                'terminal' => (int) config('sisventas.terminal'),
                'open_place' => CashSession::place(),
                'currency' => config()->string('sisventas.currency'),
                'user_id' => $user->id,
                'opening_amount' => $amount,
                'opened_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['cash' => 'La caja ya está abierta.']);
        }
    }
}
