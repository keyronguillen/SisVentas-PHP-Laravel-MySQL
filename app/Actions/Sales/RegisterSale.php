<?php

namespace App\Actions\Sales;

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
     * @param  array{customer_id: int|null, receipt_type: string, payment_method: string, payment_detail: string|null}  $data
     * @param  non-empty-list<array{product_id: int, quantity: int, unit_price: numeric-string, discount: numeric-string, tax_rate: numeric-string}>  $items
     */
    public function handle(User $user, array $data, array $items, ?CarbonImmutable $at = null): Sale
    {
        $at = ($at ?? CarbonImmutable::now())->utc();

        return DB::transaction(function () use ($user, $data, $items, $at): Sale {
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

            $sale = new Sale([...$data, ...Arr::except(Money::sum($lines), 'taxes'), 'created_at' => $at]);
            $sale->user()->associate($user);

            foreach ($items as $item) {
                Product::query()->whereKey($item['product_id'])->decrement('stock', $item['quantity']);
            }

            // El número va al final: mientras está bloqueado, otras ventas de la misma caja esperan.
            $sale->fill(ReceiptNumber::next($data['receipt_type']))->save();
            $sale->items()->createMany(array_map(fn (array $line): array => Arr::except($line, 'base'), $lines));
            DocumentDraft::forSale($sale->load('items.product'))->save();

            return $sale;
        }, attempts: 3);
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
