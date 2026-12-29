<?php

namespace App\Actions\Sales;

use App\Enums\NoteOperation;
use App\Models\Document;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\DocumentDraft;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrige una venta con una nota de crédito o débito, sin tocar el documento original.
 */
class RegisterNote
{
    /**
     * Al anular se acredita todo lo que quede. Una venta anterior a la numeración no tiene
     * documento que corregir: solo se puede anular, y sin nota.
     *
     * @param  array<int, numeric-string>  $amounts  Por id de línea: unidades devueltas, o importe sin impuesto.
     */
    public function handle(User $user, Sale $sale, NoteOperation $operation, string $reason, array $amounts = [], bool $restock = true, ?CarbonImmutable $at = null): ?Document
    {
        $at ??= CarbonImmutable::now();

        $note = DB::transaction(function () use ($user, $sale, $operation, $reason, $amounts, $restock, $at): ?Document {
            // Bloquear la venta ordena sus notas: ninguna puede acreditar lo mismo que otra.
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['sale' => 'Esta venta ya estaba anulada.']);
            }

            $voids = $operation === NoteOperation::Void;

            if (! $voids && $locked->number === null) {
                throw ValidationException::withMessages(['sale' => 'Esta venta no tiene número de comprobante: solo se puede anular.']);
            }

            $changes = $this->changes($locked, $operation, $amounts);

            if ($changes === []) {
                throw ValidationException::withMessages($voids
                    ? ['sale' => 'Las notas de esta venta ya la acreditan por completo.']
                    : ['amounts' => 'Escribe la cantidad o el importe de al menos un artículo.']);
            }

            $total = '0.00';

            foreach ($changes as ['item' => $item, 'quantity' => $quantity, 'base' => $base, 'tax' => $tax]) {
                $change = $operation === NoteOperation::Charge ? 'increment' : 'decrement';
                $item->newQuery()->whereKey($item->id)->{$change.'Each'}(['base_adjustment' => $base, 'tax_adjustment' => $tax]);
                $total = bcadd($total, bcadd($base, $tax, 2), 2);

                if ($quantity > 0) {
                    $item->newQuery()->whereKey($item->id)->increment('returned', $quantity);

                    if ($voids || $restock) {
                        Product::query()->whereKey($item->product_id)->increment('stock', $quantity);
                    }
                }
            }

            $locked->adjustment = $operation === NoteOperation::Charge ? bcadd($locked->adjustment, $total, 2) : bcsub($locked->adjustment, $total, 2);

            if ($voids) {
                $locked->cancelled_at = $at->utc();
                $locked->canceller()->associate($user);
            }

            $locked->save();

            if ($locked->number === null) {
                return null;
            }

            $note = DocumentDraft::forNote($locked, $user, $operation, $reason, $changes, $at->utc());
            $note->save();

            return $note;
        }, attempts: 3);

        $sale->refresh();

        return $note;
    }

    /**
     * Lo que cambia en cada línea, con su impuesto. Ningún crédito supera lo que queda de ella.
     *
     * @param  array<int, numeric-string>  $amounts
     * @return list<array{item: SaleItem, quantity: int, base: numeric-string, tax: numeric-string}>
     */
    public function changes(Sale $sale, NoteOperation $operation, array $amounts): array
    {
        $changes = $errors = [];

        // Por orden de artículo, como al vender, para que dos operaciones no se bloqueen entre sí.
        foreach ($sale->items()->with('product')->orderBy('product_id')->get() as $item) {
            if ($operation === NoteOperation::Void) {
                if ($item->remainingQuantity() > 0 || bccomp($item->remainingBase(), '0', 2) > 0) {
                    $changes[] = ['item' => $item, 'quantity' => $item->remainingQuantity(), 'base' => $item->remainingBase(), 'tax' => $item->remainingTax()];
                }

                continue;
            }

            $amount = $amounts[$item->id] ?? '0';

            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            if ($operation === NoteOperation::Charge) {
                $changes[] = ['item' => $item, 'quantity' => 0, 'base' => bcadd($amount, '0', 2), 'tax' => Money::tax($amount, $item->tax_rate)];

                continue;
            }

            $returns = $operation === NoteOperation::Return;
            $limit = $returns ? (string) $item->remainingQuantity() : $item->remainingBase();

            if (bccomp($amount, $limit, 2) > 0) {
                $errors["amounts.{$item->id}"] = $returns ? "Quedan {$limit} por devolver." : "Quedan {$limit} por rebajar.";

                continue;
            }

            // Devolver las últimas unidades se lleva también los céntimos de los redondeos.
            $isLast = bccomp($amount, $limit, 2) === 0;
            $base = match (true) {
                $isLast => $item->remainingBase(),
                $returns => bcadd(bcdiv(bcmul($item->remainingBase(), $amount, 2), $limit, 6), '0.005', 2),
                default => bcadd($amount, '0', 2),
            };
            $changes[] = [
                'item' => $item,
                'quantity' => $returns ? (int) $amount : 0,
                'base' => $base,
                'tax' => $isLast ? $item->remainingTax() : Money::min($item->remainingTax(), Money::tax($base, $item->tax_rate)),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $changes;
    }
}
