<?php

namespace App\Models;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Comprobante o nota tal como se emitió: guarda su propia copia de todos los datos y no se
 * puede cambiar ni borrar. Se prepara con App\Support\DocumentDraft.
 *
 * @phpstan-type Party array{name: string, document: string|null, document_type: string|null, document_number: string|null, economic_activity: string|null, postal_code?: string|null, address: string|null, phone: string|null, email: string|null}
 * @phpstan-type Line array{item_id: int, code: string, name: string, unit: string, fiscal_code: string|null, quantity: int, unit_price: numeric-string, discount: numeric-string, tax_rate: numeric-string, tax_code: string|null, base: numeric-string, tax: numeric-string}
 * @phpstan-type Content array{title: string, business_name: string, timezone: string, country: string, issuer: Party, customer: Party|null, seller: string, payment?: array{method: string, label: string, detail: string|null}|null, payments?: list<array{method: string, label: string, detail: string|null, amount: numeric-string, received?: numeric-string}>, due_on?: string|null, lines: list<Line>, note: array{operation: string, label: string, reason: string, references: list<array{type: string, label: string, issued_at: string}>}|null}
 *
 * @property int $id
 * @property int $sale_id
 * @property int $user_id
 * @property string $type
 * @property int|null $branch
 * @property int|null $terminal
 * @property int|null $number
 * @property string $currency
 * @property numeric-string $subtotal
 * @property numeric-string $tax
 * @property numeric-string $total
 * @property Content $content
 * @property string $hash
 * @property CarbonImmutable $issued_at
 * @property Sale $sale
 */
#[Unguarded]
class Document extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            $document->hash = $document->fingerprint();
        });
        static::updating(fn () => throw new LogicException('Un documento emitido no se modifica: corrígelo con una nota.'));
        static::deleting(fn () => throw new LogicException('Un documento emitido no se borra: corrígelo con una nota.'));
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function isNote(): bool
    {
        return $this->content['note'] !== null;
    }

    /**
     * Falso si alguien cambió la fila directamente en la base de datos.
     */
    public function isIntact(): bool
    {
        return ! $this->exists || hash_equals($this->hash, $this->fingerprint());
    }

    /**
     * Tipo y número, por ejemplo "Factura 001-00001-0000000012". Los comprobantes de ventas
     * anteriores a la numeración no llevan número.
     */
    public function label(): string
    {
        return trim($this->content['title'].' '.self::formatNumber($this->branch, $this->terminal, $this->number));
    }

    public static function formatNumber(?int $branch, ?int $terminal, ?int $number): ?string
    {
        return $number === null ? null : sprintf('%03d-%05d-%010d', $branch, $terminal, $number);
    }

    public function money(string $amount): string
    {
        return Money::format($amount, $this->currency);
    }

    public function date(): string
    {
        return $this->issued_at->timezone($this->content['timezone'])->format('d/m/Y H:i');
    }

    /**
     * Impuesto por cada porcentaje, de mayor a menor.
     *
     * @return list<array{rate: numeric-string, tax: numeric-string}>
     */
    public function taxes(): array
    {
        return Money::sum($this->content['lines'])['taxes'];
    }

    /**
     * Datos del emisor para el encabezado; solo los que estén rellenos.
     *
     * @return list<string>
     */
    public function issuerLines(): array
    {
        $issuer = $this->content['issuer'];

        return array_values(array_filter([
            $issuer['name'], $issuer['document'], $issuer['address'], implode(' · ', array_filter([$issuer['phone'], $issuer['email']])),
        ]));
    }

    public function customerName(): string
    {
        return $this->content['customer']['name'] ?? 'Cliente general';
    }

    /**
     * Fecha límite de una venta a crédito.
     */
    public function dueDate(): ?string
    {
        $due = $this->content['due_on'] ?? null;

        return $due === null ? null : CarbonImmutable::parse($due)->format('d/m/Y');
    }

    /**
     * Lo pagado al emitirlo. El importe solo se indica cuando no es el total.
     *
     * @return list<string>
     */
    public function paymentLines(): array
    {
        // Los primeros documentos guardaban un único pago, sin importe.
        $payments = $this->content['payments'] ?? array_filter([$this->content['payment'] ?? null]);
        $lines = [];

        foreach ($payments as $payment) {
            $isPartial = isset($payment['amount']) && bccomp($payment['amount'], $this->total, 2) !== 0;
            $lines[] = $payment['label']
                .($payment['detail'] === null ? '' : " ({$payment['detail']})")
                .($isPartial ? ': '.$this->money($payment['amount']) : '');
        }

        return $lines;
    }

    /**
     * Efectivo entregado y vuelto de cada pago en que se anotó.
     *
     * @return list<array{received: numeric-string, change: numeric-string}>
     */
    public function changeLines(): array
    {
        $lines = [];

        foreach ($this->content['payments'] ?? [] as $payment) {
            if (isset($payment['received'])) {
                $lines[] = ['received' => $payment['received'], 'change' => bcsub($payment['received'], $payment['amount'], 2)];
            }
        }

        return $lines;
    }

    private function fingerprint(): string
    {
        return hash('sha256', implode("\n", [
            $this->sale_id, $this->user_id, $this->type, $this->branch, $this->terminal, $this->number, $this->currency,
            $this->subtotal, $this->tax, $this->total, $this->issued_at->utc()->format('Y-m-d H:i:s'), $this->getAttributes()['content'],
        ]));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch' => 'integer',
            'terminal' => 'integer',
            'number' => 'integer',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'content' => 'array',
            'issued_at' => 'datetime',
        ];
    }
}
