<?php

namespace App\Support;

use App\Enums\NoteOperation;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/**
 * Prepara documentos sin guardarlos, copiando los datos que tengan en ese momento
 * el negocio, el cliente y los artículos.
 *
 * @phpstan-import-type Party from Document
 * @phpstan-import-type Line from Document
 */
class DocumentDraft
{
    public static function forSale(Sale $sale): Document
    {
        $lines = [];

        foreach ($sale->items as $item) {
            $lines[] = [
                'item_id' => $item->id,
                'code' => $item->product->code,
                'name' => $item->product->name,
                'unit' => $item->product->unit,
                'fiscal_code' => $item->product->fiscal_code,
                ...$item->only('quantity', 'unit_price', 'discount', 'tax_rate', 'tax_code', 'tax'),
                'base' => $item->total(),
            ];
        }

        /** @var array<string, string> $titles */
        $titles = config('sisventas.receipt_types');

        $document = new Document([
            ...$sale->only('user_id', 'branch', 'terminal', 'number', 'subtotal', 'tax', 'total'),
            'type' => $sale->receipt_type,
            'currency' => config()->string('sisventas.currency'),
            'issued_at' => $sale->created_at,
            'content' => [
                'title' => $titles[$sale->receipt_type] ?? $sale->receipt_type,
                ...self::business(),
                'customer' => $sale->customer === null ? null : self::customer($sale->customer),
                'seller' => $sale->user->name,
                'payments' => $sale->payments->filter(fn (Payment $payment): bool => ! $payment->isCancelled())->values()->map(fn (Payment $payment): array => [
                    'method' => $payment->method,
                    'label' => $payment->methodLabel(),
                    'detail' => $payment->detail,
                    'amount' => $payment->amount,
                    ...($payment->received === null ? [] : ['received' => $payment->received]),
                ])->all(),
                'due_on' => $sale->due_on?->toDateString(),
                'lines' => $lines,
                'note' => null,
            ],
        ]);

        return $document->sale()->associate($sale);
    }

    /**
     * @param  list<array{item: SaleItem, quantity: int, base: numeric-string, tax: numeric-string}>  $changes
     */
    public static function forNote(Sale $sale, User $user, NoteOperation $operation, string $reason, array $changes, CarbonImmutable $at): Document
    {
        $original = $sale->document();
        $type = $operation->documentType();
        $sold = array_column($original->content['lines'], null, 'item_id');
        $lines = [];

        foreach ($changes as $change) {
            $lines = [...$lines, ...self::changeLines($sold[$change['item']->id], $change['quantity'], $change['base'], $change['tax'])];
        }

        // El saldo incluye los cargos: un crédito se refiere a la venta y a sus notas de débito.
        $references = $sale->documents->filter(fn (Document $document): bool => ! $document->isNote() || $document->type === 'debit_note');

        /** @var array<string, string> $titles */
        $titles = config('sisventas.note_types');

        $document = new Document([
            ...ReceiptNumber::next($type),
            ...Arr::except(Money::sum($lines), 'taxes'),
            'user_id' => $user->id,
            'type' => $type,
            // La de la venta, aunque el negocio haya cambiado de moneda después.
            'currency' => $original->currency,
            'issued_at' => $at,
            'content' => [
                'title' => $titles[$type],
                ...self::business(),
                'customer' => $original->content['customer'],
                'seller' => $user->name,
                'lines' => $lines,
                'note' => [
                    'operation' => $operation->value,
                    'label' => $operation->label(),
                    'reason' => $reason,
                    'references' => array_values(($type === 'debit_note' ? $references->take(1) : $references)->map(fn (Document $document): array => [
                        'type' => $document->type,
                        'label' => $document->label(),
                        'issued_at' => $document->issued_at->utc()->toIso8601String(),
                    ])->all()),
                ],
            ],
        ]);

        return $document->sale()->associate($sale);
    }

    /**
     * Unidades a su precio original y, si el importe es mayor por un cargo, el resto aparte.
     *
     * @param  Line  $sold  Línea del comprobante: nombre, códigos y precio son los de la venta.
     * @param  numeric-string  $base
     * @param  numeric-string  $tax
     * @return list<Line>
     */
    private static function changeLines(array $sold, int $quantity, string $base, string $tax): array
    {
        $lines = [];

        if ($quantity > 0) {
            $full = Money::line($quantity, $sold['unit_price']);
            $part = Money::min($base, $full);
            $partTax = $part === $base ? $tax : Money::min($tax, Money::tax($part, $sold['tax_rate']));
            $lines[] = [...$sold, 'quantity' => $quantity, 'discount' => bcsub($full, $part, 2), 'base' => $part, 'tax' => $partTax];
            $base = bcsub($base, $part, 2);
            $tax = bcsub($tax, $partTax, 2);
        }

        if (bccomp($base, '0', 2) > 0) {
            $lines[] = [...$sold, 'quantity' => 1, 'unit_price' => $base, 'discount' => '0.00', 'base' => $base, 'tax' => $tax];
        }

        return $lines;
    }

    /**
     * @return array{business_name: string, timezone: string, country: string, issuer: Party}
     */
    private static function business(): array
    {
        $value = fn (string $name): string => config()->string("sisventas.{$name}");

        return [
            'business_name' => $value('business_name'),
            'timezone' => $value('timezone'),
            'country' => $value('country'),
            'issuer' => [
                'name' => $value('legal_name'),
                'document' => self::documentLabel($value('document_type'), $value('document_number')),
                'document_type' => $value('document_type'),
                'document_number' => $value('document_number'),
                'economic_activity' => $value('economic_activity'),
                'postal_code' => $value('postal_code'),
                'address' => $value('address'),
                'phone' => $value('phone'),
                'email' => $value('email'),
            ],
        ];
    }

    /**
     * @return Party
     */
    private static function customer(Customer $customer): array
    {
        return [
            'name' => $customer->name,
            'document' => self::documentLabel($customer->document_type, $customer->document_number),
            'document_type' => $customer->document_type,
            'document_number' => $customer->document_number,
            'economic_activity' => $customer->economic_activity,
            'address' => $customer->address,
            'phone' => $customer->phone,
            'email' => $customer->email,
        ];
    }

    private static function documentLabel(?string $type, ?string $number): ?string
    {
        return $number === null || $number === '' ? null : Fiscal::label('document_types', (string) $type).' '.$number;
    }
}
