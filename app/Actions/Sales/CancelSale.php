<?php

namespace App\Actions\Sales;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelSale
{
    /**
     * Anula la venta y devuelve sus unidades al stock.
     */
    public function handle(User $user, Sale $sale): void
    {
        DB::transaction(function () use ($user, $sale): void {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['sale' => 'Esta venta ya estaba anulada.']);
            }

            foreach ($locked->items()->orderBy('product_id')->get() as $item) {
                Product::query()->whereKey($item->product_id)->increment('stock', $item->quantity);
            }

            $locked->cancelled_at = now();
            $locked->canceller()->associate($user);
            $locked->save();
        }, attempts: 3);

        $sale->refresh();
    }
}
