<?php

namespace App\Actions\Purchases;

use App\Actions\Cash\RegisterCashMovement;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelPurchasePayment
{
    public function __construct(private readonly RegisterCashMovement $registerMovement) {}

    /**
     * Anula un pago anotado por error. No se borra: queda a la vista y deja de contar. Si salió de
     * una caja que sigue abierta, se le devuelve; un arqueo ya cerrado no cambia.
     */
    public function handle(User $user, PurchasePayment $payment): void
    {
        DB::transaction(function () use ($user, $payment): void {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($payment->purchase_id);
            $locked = PurchasePayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['payment' => 'Este pago ya estaba anulado.']);
            }

            $paid = bcsub($purchase->paid, $locked->amount, 2);

            if (bccomp($paid, '0', 2) < 0) {
                throw ValidationException::withMessages(['payment' => 'El proveedor ya devolvió parte de este dinero. Anula antes la devolución.']);
            }

            if ($locked->cashMovement !== null) {
                $this->registerMovement->reverse($user, $locked->cashMovement);
            }

            $purchase->update(['paid' => $paid]);
            $locked->update(['cancelled_at' => now(), 'cancelled_by' => $user->id]);
        }, attempts: 3);
    }
}
