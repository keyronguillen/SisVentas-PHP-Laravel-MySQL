<?php

namespace App\Actions\Sales;

use App\Enums\NoteOperation;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;

class CancelSale
{
    public function __construct(private readonly RegisterNote $registerNote) {}

    /**
     * Anula la venta con una nota de crédito y devuelve sus unidades al stock.
     */
    public function handle(User $user, Sale $sale, ?CarbonImmutable $at = null): void
    {
        $this->registerNote->handle($user, $sale, NoteOperation::Void, NoteOperation::Void->label(), at: $at);
    }
}
