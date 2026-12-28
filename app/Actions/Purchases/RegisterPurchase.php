<?php

namespace App\Actions\Purchases;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterPurchase
{
    /**
     * Guarda la compra y suma sus unidades al stock, todo o nada.
     *
     * @param  array{supplier_id: int, receipt_type: string, receipt_number: string|null, purchased_on: string, tax_rate: numeric-string}  $data
     * @param  non-empty-list<array{product_id: int, quantity: int, unit_cost: numeric-string}>  $items
     */
    public function handle(User $user, array $data, array $items): Purchase
    {
        return DB::transaction(function () use ($user, $data, $items): Purchase {
            // Bloquear al proveedor evita registrar dos veces el mismo comprobante a la vez.
            Supplier::query()->lockForUpdate()->findOrFail($data['supplier_id']);
            $this->ensureReceiptIsNew($data);

            $purchase = new Purchase([
                ...$data,
                ...Money::totals(
                    array_map(fn (array $item): array => ['quantity' => $item['quantity'], 'price' => $item['unit_cost']], $items),
                    $data['tax_rate'],
                ),
            ]);
            $purchase->user()->associate($user);
            $purchase->save();

            // El stock va antes que las líneas y siempre en el mismo orden. Insertar una línea bloquea
            // su artículo, y al revés dos compras simultáneas podrían quedarse esperándose.
            $quantities = array_column($items, 'quantity', 'product_id');
            ksort($quantities);

            foreach ($quantities as $productId => $quantity) {
                Product::query()->whereKey($productId)->increment('stock', $quantity);
            }

            $purchase->items()->createMany($items);

            return $purchase;
        }, attempts: 3);
    }

    /**
     * @param  array{supplier_id: int, receipt_type: string, receipt_number: string|null, purchased_on: string, tax_rate: numeric-string}  $data
     */
    private function ensureReceiptIsNew(array $data): void
    {
        if ($data['receipt_number'] === null) {
            return;
        }

        $exists = Purchase::query()
            ->where('supplier_id', $data['supplier_id'])
            ->where('receipt_type', $data['receipt_type'])
            ->where('receipt_number', $data['receipt_number'])
            ->whereNull('cancelled_at')
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'receipt_number' => 'Ya registraste este comprobante para este proveedor.',
            ]);
        }
    }
}
