<?php

namespace App\Actions\Purchases;

use App\Actions\Cash\RegisterCashMovement;
use App\Models\CashSession;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterPurchasePayment
{
    public function __construct(private readonly RegisterCashMovement $registerMovement) {}

    /**
     * Anota un pago al proveedor o, con $refund, dinero que él devuelve. Nunca más de lo que falta
     * en ese sentido. Con $fromCash, el efectivo sale de la caja abierta, o entra en ella.
     *
     * @param  numeric-string  $amount  Siempre en positivo.
     */
    public function handle(User $user, Purchase $purchase, string $method, ?string $detail, string $amount, bool $refund = false, bool $fromCash = false, ?CarbonImmutable $at = null): PurchasePayment
    {
        $payment = DB::transaction(function () use ($user, $purchase, $method, $detail, $amount, $refund, $fromCash, $at): PurchasePayment {
            // Bloquear la compra impide pagar dos veces el mismo saldo.
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $pending = $refund ? bcmul($locked->due(), '-1', 2) : $locked->due();

            if (bccomp($pending, '0', 2) <= 0) {
                throw ValidationException::withMessages(['amount' => $refund ? 'No queda nada por recuperar.' : 'Esta compra ya está pagada.']);
            }

            if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, $pending, 2) > 0) {
                throw ValidationException::withMessages(['amount' => "Escribe un importe entre 0.01 y {$pending}."]);
            }

            $movement = null;

            if ($fromCash && $method === CashSession::CASH) {
                $reason = "Compra n.º {$locked->id}: ".($refund ? 'devolución de ' : 'pago a ').$locked->supplier->name;
                $movement = $this->registerMovement->handle($user, $amount, Str::limit($reason, 177), out: ! $refund);
            }

            $signed = $refund ? bcmul($amount, '-1', 2) : bcadd($amount, '0', 2);
            $locked->update(['paid' => bcadd($locked->paid, $signed, 2)]);

            return $locked->payments()->create([
                'user_id' => $user->id,
                'cash_movement_id' => $movement?->id,
                'method' => $method,
                'detail' => $detail,
                'amount' => $signed,
                'paid_at' => ($at ?? CarbonImmutable::now())->utc(),
            ]);
        }, attempts: 3);

        $purchase->refresh();

        return $payment;
    }
}
