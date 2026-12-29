<?php

namespace App\Actions\Sales;

use App\Models\CashSession;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterPayment
{
    /**
     * Anota un abono del cliente o, con $refund, dinero que se le devuelve. Nunca más de lo que
     * falta en ese sentido.
     *
     * @param  numeric-string  $amount  Siempre en positivo.
     * @param  numeric-string|null  $received  Efectivo que entregó el cliente, si hubo que dar vuelto.
     */
    public function handle(User $user, Sale $sale, string $method, ?string $detail, string $amount, bool $refund = false, ?CarbonImmutable $at = null, ?string $received = null): Payment
    {
        $payment = DB::transaction(function () use ($user, $sale, $method, $detail, $amount, $refund, $at, $received): Payment {
            // Bloquear la venta impide que dos cajas cobren el mismo saldo.
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $pending = $refund ? bcmul($locked->due(), '-1', 2) : $locked->due();

            if (bccomp($pending, '0', 2) <= 0) {
                throw ValidationException::withMessages(['amount' => $refund ? 'No queda nada por devolver.' : 'Esta venta ya está pagada.']);
            }

            if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, $pending, 2) > 0) {
                throw ValidationException::withMessages(['amount' => "Escribe un importe entre 0.01 y {$pending}."]);
            }

            $received = $refund ? null : Payment::checkReceived($method, $amount, $received, 'received');
            $signed = $refund ? bcmul($amount, '-1', 2) : bcadd($amount, '0', 2);
            $locked->paid = bcadd($locked->paid, $signed, 2);
            $locked->save();

            return $locked->payments()->create([
                'user_id' => $user->id,
                'cash_session_id' => $at === null ? CashSession::current('share')?->id : null,
                'method' => $method,
                'detail' => $detail,
                'amount' => $signed,
                'balance' => $locked->due(),
                'received' => $received,
                'paid_at' => ($at ?? CarbonImmutable::now())->utc(),
            ]);
        }, attempts: 3);

        $sale->refresh();

        return $payment;
    }
}
