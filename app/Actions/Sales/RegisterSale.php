<?php

namespace App\Actions\Sales;

use App\Models\CashSession;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\DocumentDraft;
use App\Support\Money;
use App\Support\ReceiptNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterSale
{
    /**
     * Guarda la venta y descuenta sus unidades del stock, todo o nada.
     *
     * "unit_price" es el precio que vio el vendedor: si ya cambió, la venta se rechaza.
     * Lo mismo pasa con "tax_rate", el impuesto de esa línea.
     *
     * Los pagos deben sumar el total, salvo a crédito, con "due_on". Uno de ellos puede ir sin
     * importe: cubre lo que falte. "received" es el efectivo entregado, si hubo que dar vuelto.
     *
     * @param  array{customer_id: int|null, receipt_type: string, due_on?: string|null, payments: list<array{method: string, detail: string|null, amount: numeric-string|null, received?: numeric-string|null}>}  $data
     * @param  non-empty-list<array{product_id: int, quantity: int, unit_price: numeric-string, discount: numeric-string, tax_rate: numeric-string}>  $items
     */
    public function handle(User $user, array $data, array $items, ?CarbonImmutable $at = null): Sale
    {
        // Una venta con fecha propia, como las de ejemplo, no pasa por la caja abierta ahora.
        $isLive = $at === null;
        $at = ($at ?? CarbonImmutable::now())->utc();

        return DB::transaction(function () use ($user, $data, $items, $at, $isLive): Sale {
            // Bloquear los artículos siempre por orden de id impide vender dos veces la misma
            // unidad y que dos ventas simultáneas se queden esperándose.
            $products = Product::query()
                ->whereKey(array_column($items, 'product_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $errors = [];

            foreach ($items as $index => $item) {
                $errors += $this->check($index, $item, $products->get($item['product_id']));
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $lines = [];

            foreach ($items as $item) {
                $base = Money::line($item['quantity'], $item['unit_price'], $item['discount']);
                $lines[] = [
                    ...$item,
                    'base' => $base,
                    'tax' => Money::tax($base, $item['tax_rate']),
                    'tax_code' => $products->get($item['product_id'])?->effectiveTaxCode(),
                ];
            }

            $sale = new Sale([...Arr::except($data, 'payments'), ...Arr::except(Money::sum($lines), 'taxes'), 'created_at' => $at]);
            $sale->user()->associate($user);

            $payments = $this->payments($sale, $data['payments'], $at);

            foreach ($items as $item) {
                Product::query()->whereKey($item['product_id'])->decrement('stock', $item['quantity']);
            }

            $session = $isLive && $payments !== [] ? CashSession::current('share') : null;

            // El número va al final: mientras está bloqueado, otras ventas de la misma caja esperan.
            $sale->fill(ReceiptNumber::next($data['receipt_type']))->save();
            $sale->items()->createMany(array_map(fn (array $line): array => Arr::except($line, 'base'), $lines));
            $sale->payments()->createMany(array_map(fn (array $payment): array => [...$payment, 'cash_session_id' => $session?->id], $payments));
            DocumentDraft::forSale($sale->load('items.product'))->save();

            return $sale;
        }, attempts: 3);
    }

    /**
     * Reparte el total entre los pagos y anota en la venta lo cobrado.
     *
     * @param  list<array{method: string, detail: string|null, amount: numeric-string|null, received?: numeric-string|null}>  $payments
     * @return list<array<string, mixed>>
     */
    private function payments(Sale $sale, array $payments, CarbonImmutable $at): array
    {
        if ($sale->isCredit() && $sale->customer_id === null) {
            throw ValidationException::withMessages(['customer_id' => 'Para vender a crédito, elige un cliente.']);
        }

        $given = '0.00';

        foreach ($payments as $payment) {
            $given = bcadd($given, $payment['amount'] ?? '0', 2);
        }

        $missing = bcsub($sale->total, $given, 2);
        $open = array_filter($payments, fn (array $payment): bool => $payment['amount'] === null);

        if (bccomp($missing, '0', 2) < 0) {
            throw ValidationException::withMessages(['payments' => 'Los pagos superan el total en '.bcmul($missing, '-1', 2).'.']);
        }

        if (count($open) > 1 || ($open !== [] && $sale->isCredit())) {
            throw ValidationException::withMessages(['payments.'.array_key_last($open).'.amount' => 'Escribe el importe de este pago.']);
        }

        if ($open === [] && ! $sale->isCredit() && bccomp($missing, '0', 2) > 0) {
            throw ValidationException::withMessages(['payments' => "Faltan {$missing} por pagar."]);
        }

        $rows = [];

        foreach ($payments as $index => $payment) {
            $amount = $payment['amount'] ?? $missing;

            // Sin nada que cobrar no hay pago que anotar, por ejemplo con un descuento del 100 %.
            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            $received = Payment::checkReceived($payment['method'], $amount, $payment['received'] ?? null, "payments.{$index}.received");
            $sale->paid = bcadd($sale->paid, $amount, 2);
            $rows[] = [...$payment, 'amount' => $amount, 'received' => $received, 'balance' => $sale->due(), 'user_id' => $sale->user_id, 'paid_at' => $at];
        }

        return $rows;
    }

    /**
     * @param  array{product_id: int, quantity: int, unit_price: numeric-string, discount: numeric-string, tax_rate: numeric-string}  $item
     * @return array<string, string>
     */
    private function check(int $index, array $item, ?Product $product): array
    {
        if ($product === null || ! $product->is_active) {
            return ["items.{$index}.product_id" => 'Este artículo ya no está activo. Quítalo para continuar.'];
        }

        if ($product->stock < $item['quantity']) {
            return ["items.{$index}.quantity" => $product->stock === 0 ? 'Sin stock.' : "Solo quedan {$product->stock}."];
        }

        /** @var numeric-string $price */
        $price = $product->price;

        if (bccomp($price, $item['unit_price'], 2) !== 0) {
            return ["items.{$index}.unit_price" => 'El precio cambió. Revisa el nuevo total y vuelve a registrar.'];
        }

        if (bccomp($product->effectiveTaxRate(), $item['tax_rate'], 2) !== 0) {
            return ["items.{$index}.unit_price" => 'El impuesto cambió. Revisa el nuevo total y vuelve a registrar.'];
        }

        if (bccomp($item['discount'], Money::line($item['quantity'], $price), 2) > 0) {
            return ["items.{$index}.discount" => 'El descuento supera el importe.'];
        }

        return [];
    }
}
