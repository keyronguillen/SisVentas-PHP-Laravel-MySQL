<?php

namespace App\Models;

use App\Support\DocumentDraft;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Se crea y se anula con las acciones de App\Actions\Sales, que mueven el stock.
 *
 * @property int $id
 * @property int|null $customer_id
 * @property int $user_id
 * @property string $receipt_type
 * @property int|null $branch
 * @property int|null $terminal
 * @property int|null $number
 * @property numeric-string $subtotal
 * @property numeric-string $tax
 * @property numeric-string $total
 * @property numeric-string $adjustment
 * @property numeric-string $paid
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable $created_at
 */
#[Unguarded]
class Sale extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['adjustment' => '0.00', 'paid' => '0.00'];

    /** Lo mismo que due(), para consultas. SQLite necesita el redondeo. */
    public const DUE = 'round(case when cancelled_at is null then total + adjustment else 0 end - paid, 2)';

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * El comprobante primero y después sus notas, por orden de emisión.
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at')->orderBy('id');
    }

    /**
     * Lo que falta por cobrar o, si es negativo, por devolver al cliente.
     *
     * @return numeric-string
     */
    public function due(): string
    {
        return bcsub($this->isCancelled() ? '0' : $this->balance(), $this->paid, 2);
    }

    public function isCredit(): bool
    {
        return $this->due_on !== null;
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null
            && bccomp($this->due(), '0', 2) > 0
            && $this->due_on->toDateString() < now(config()->string('sisventas.timezone'))->toDateString();
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function customerName(): string
    {
        return $this->customer->name ?? 'Cliente general';
    }

    /**
     * Su comprobante. Las ventas anteriores a la numeración no guardaron ninguno: se
     * muestra uno provisional con los datos actuales.
     */
    public function document(): Document
    {
        return $this->documents->first(fn (Document $document): bool => ! $document->isNote()) ?? DocumentDraft::forSale($this);
    }

    /**
     * @return Collection<int, Document>
     */
    public function notes(): Collection
    {
        return $this->documents->filter(fn (Document $document): bool => $document->isNote());
    }

    /**
     * Total después de sus notas.
     *
     * @return numeric-string
     */
    public function balance(): string
    {
        return bcadd($this->total, $this->adjustment, 2);
    }

    public function isAdjusted(): bool
    {
        return bccomp($this->adjustment, '0', 2) !== 0;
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
            'adjustment' => 'decimal:2',
            'paid' => 'decimal:2',
            'due_on' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }
}
