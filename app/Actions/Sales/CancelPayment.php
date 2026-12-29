<?php

namespace App\Actions\Sales;

use App\Models\CashSession;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelPayment
{
    /**
     * Anula un pago anotado por error. No se borra: queda a la vista y deja de contar, también en
     * la caja si sigue abierta. Un arqueo ya cerrado no cambia.
     */
    public function handle(User $user, Payment $payment): void
    {
        DB::transaction(function () use ($user, $payment): void {
            $sale = Sale::query()->lockForUpdate()->findOrFail($payment->sale_id);
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['payment' => 'Este pago ya estaba anulado.']);
            }

            if ($locked->cash_session_id !== null) {
                CashSession::query()->sharedLock()->find($locked->cash_session_id);
            }

            $paid = bcsub($sale->paid, $locked->amount, 2);

            if (bccomp($paid, '0', 2) < 0) {
                throw ValidationException::withMessages(['payment' => 'Parte de este dinero ya se devolvió al cliente. Anula antes el reembolso.']);
            }

            $sale->update(['paid' => $paid]);
            $locked->update(['cancelled_at' => now(), 'cancelled_by' => $user->id]);
        }, attempts: 3);
    }
}
