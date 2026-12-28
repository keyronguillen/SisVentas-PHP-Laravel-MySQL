<?php

namespace App\Actions\Purchases;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelPurchase
{
    /**
     * Anula la compra y retira sus unidades del stock. Falla si alguna ya no está.
     */
    public function handle(User $user, Purchase $purchase): void
    {
        DB::transaction(function () use ($user, $purchase): void {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['purchase' => 'Esta compra ya estaba anulada.']);
            }

            foreach ($locked->items()->orderBy('product_id')->get() as $item) {
                // La condición y la resta van en la misma sentencia: el stock nunca queda negativo.
                $updated = Product::query()
                    ->whereKey($item->product_id)
                    ->where('stock', '>=', $item->quantity)
                    ->decrement('stock', $item->quantity);

                if ($updated === 0) {
                    $product = Product::findOrFail($item->product_id);

                    throw ValidationException::withMessages([
                        'purchase' => "No se puede anular: entraron {$item->quantity} unidades de {$product->name} y solo quedan {$product->stock}.",
                    ]);
                }
            }

            $locked->cancelled_at = now();
            $locked->canceller()->associate($user);
            $locked->save();
        }, attempts: 3);

        $purchase->refresh();
    }
}
