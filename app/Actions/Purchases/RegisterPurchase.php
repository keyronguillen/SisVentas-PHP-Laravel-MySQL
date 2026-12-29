<?php

namespace App\Actions\Purchases;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterPurchase
{
    public function __construct(private readonly RegisterPurchasePayment $registerPayment) {}

    /**
     * Guarda la compra y suma sus unidades al stock, todo o nada.
     *
     * Al contado, "payment" cubre el total; sin él, se da por pagada sin anotar cómo. A crédito, con
     * "due_on", es el anticipo y puede faltar.
     *
     * @param  array{supplier_id: int, receipt_type: string, receipt_number: string|null, purchased_on: string, tax_rate: numeric-string, due_on?: string|null, payment?: array{method: string, detail: string|null, amount: numeric-string|null, from_cash?: bool}|null}  $data
     * @param  non-empty-list<array{product_id: int, quantity: int, unit_cost: numeric-string}>  $items
     */
    public function handle(User $user, array $data, array $items, ?CarbonImmutable $at = null): Purchase
    {
        return DB::transaction(function () use ($user, $data, $items, $at): Purchase {
            // Bloquear al proveedor evita registrar dos veces el mismo comprobante a la vez.
            Supplier::query()->lockForUpdate()->findOrFail($data['supplier_id']);
            $this->ensureReceiptIsNew($data);

            $purchase = new Purchase([
                ...Arr::except($data, 'payment'),
                ...Money::totals(
                    array_map(fn (array $item): array => ['quantity' => $item['quantity'], 'price' => $item['unit_cost']], $items),
                    $data['tax_rate'],
                ),
            ]);
            $purchase->user()->associate($user);
            $payment = $data['payment'] ?? null;

            if ($payment === null && ! $purchase->isCredit()) {
                $purchase->paid = $purchase->total;
            }

            $purchase->save();

            // El stock va antes que las líneas y siempre en el mismo orden. Insertar una línea bloquea
            // su artículo, y al revés dos compras simultáneas podrían quedarse esperándose.
            $quantities = array_column($items, 'quantity', 'product_id');
            ksort($quantities);

            foreach ($quantities as $productId => $quantity) {
                Product::query()->whereKey($productId)->increment('stock', $quantity);
            }

            $purchase->items()->createMany($items);

            // Sin nada que pagar no hay pago que anotar, por ejemplo en una donación.
            if ($payment !== null && bccomp($purchase->total, '0', 2) > 0) {
                $amount = $purchase->isCredit() ? $payment['amount'] ?? '0' : $purchase->total;
                $this->registerPayment->handle($user, $purchase, $payment['method'], $payment['detail'], $amount, fromCash: $payment['from_cash'] ?? false, at: $at);
            }

            return $purchase;
        }, attempts: 3);
    }

    /**
     * @param  array{supplier_id: int, receipt_type: string, receipt_number: string|null, purchased_on: string, tax_rate: numeric-string, due_on?: string|null, payment?: array{method: string, detail: string|null, amount: numeric-string|null, from_cash?: bool}|null}  $data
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
