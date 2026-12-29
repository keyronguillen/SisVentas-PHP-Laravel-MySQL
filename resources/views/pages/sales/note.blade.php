<?php

use App\Actions\Sales\RegisterNote;
use App\Enums\NoteOperation;
use App\Enums\Permission;
use App\Models\Document;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Corregir venta')] class extends Component {
    #[Locked]
    public Sale $sale;

    public string $operation = '';
    public string $reason = '';
    public bool $restock = true;

    /** @var array<int, string> Cantidad o importe de cada línea, por su id. */
    public array $amounts = [];

    public function boot(): void
    {
        $this->authorize(Permission::CancelSales->value);
    }

    public function mount(Sale $sale): void
    {
        $this->sale = $sale;
        $this->operation = NoteOperation::Return->value;

        if ($sale->isCancelled() || $sale->number === null) {
            $this->redirectRoute('sales.show', $sale, navigate: true);
        }
    }

    public function updatedOperation(): void
    {
        // Un 2 puede ser dos unidades o un importe de 2: al cambiar de motivo se empieza de nuevo.
        $this->reset('amounts');
        $this->resetValidation();
    }

    #[Computed]
    public function document(): Document
    {
        return $this->sale->document();
    }

    /**
     * @return Collection<int, SaleItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->sale->items()->orderBy('id')->get()->keyBy('id');
    }

    /**
     * Totales provisionales; los valores incompletos o excesivos aún no cuentan.
     *
     * @return array{subtotal: numeric-string, tax: numeric-string, total: numeric-string, taxes: list<array{rate: numeric-string, tax: numeric-string}>}
     */
    #[Computed]
    public function totals(): array
    {
        $operation = NoteOperation::tryFrom($this->operation);
        $lines = [];

        try {
            $changes = $operation === null || $operation === NoteOperation::Void
                ? []
                : app(RegisterNote::class)->changes($this->sale, $operation, $this->cleanAmounts($operation));
        } catch (ValidationException) {
            $changes = [];
        }

        foreach ($changes as $change) {
            $lines[] = ['base' => $change['base'], 'tax_rate' => $change['item']->tax_rate, 'tax' => $change['tax']];
        }

        return Money::sum($lines);
    }

    public function save(RegisterNote $register): void
    {
        $this->reason = trim($this->reason);
        $isReturn = $this->operation === NoteOperation::Return->value;

        $this->validate([
            'operation' => ['required', Rule::in(array_column(NoteOperation::selectable(), 'value'))],
            'reason' => ['required', 'string', 'max:180'],
            'restock' => ['boolean'],
            'amounts' => ['array'],
            'amounts.*' => $isReturn
                ? ['nullable', 'integer', 'between:0,100000']
                : ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'],
        ], attributes: ['reason' => 'explicación', 'amounts.*' => $isReturn ? 'cantidad' : 'importe']);

        $operation = NoteOperation::from($this->operation);

        try {
            $note = $register->handle(Auth::user(), $this->sale, $operation, $this->reason, $this->cleanAmounts($operation), $this->restock);
        } catch (ValidationException $exception) {
            // Otra nota pudo cambiar lo que queda.
            $this->sale->refresh();
            unset($this->items, $this->totals);

            throw $exception;
        }

        Flux::toast(variant: 'success', text: $note?->label().' registrada.');
        $this->redirectRoute('sales.show', $this->sale, navigate: true);
    }

    /**
     * @return array<int, numeric-string>
     */
    private function cleanAmounts(NoteOperation $operation): array
    {
        $pattern = $operation === NoteOperation::Return ? '/^\d{1,6}$/' : '/^\d{1,10}(\.\d{1,2})?$/';
        $amounts = [];

        foreach ($this->amounts as $id => $amount) {
            if (is_scalar($amount) && is_numeric($amount) && preg_match($pattern, (string) $amount) === 1) {
                $amounts[(int) $id] = (string) $amount;
            }
        }

        return $amounts;
    }
}; ?>

@php($isReturn = $operation === NoteOperation::Return->value)
@php($isCharge = $operation === NoteOperation::Charge->value)

<section class="w-full space-y-6">
    <x-page-header :title="'Corregir venta n.º '.$sale->id" :subtitle="$this->document->label().' no cambia: se emite una nota de '.($isCharge ? 'débito' : 'crédito')" />

    @error('sale')
        <flux:callout variant="danger" icon="x-circle" :heading="$message" />
    @enderror

    <form wire:submit="save" class="space-y-6">
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <flux:select wire:model.live="operation" label="Motivo" required>
                @foreach (NoteOperation::selectable() as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="reason" label="Explicación" placeholder="Aparece en la nota" maxlength="180" autocomplete="off" required />
        </div>

        @if ($isReturn)
            <flux:checkbox wire:model="restock" label="Las unidades vuelven al stock" description="Quita la marca si llegaron dañadas o no se pueden vender." />
        @endif

        <flux:error name="amounts" :nested="false" />

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Artículo</flux:table.column>
                <flux:table.column align="end" class="max-sm:hidden">Vendidas</flux:table.column>
                <flux:table.column align="end">{{ $isReturn ? 'Sin devolver' : 'Importe actual' }}</flux:table.column>
                <flux:table.column>{{ $isReturn ? 'Devuelve' : ($isCharge ? 'Sumar, sin impuesto' : 'Rebajar, sin impuesto') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->document->content['lines'] as $line)
                    @php($item = $this->items[$line['item_id']])
                    <flux:table.row :key="$operation.'-'.$item->id">
                        <flux:table.cell variant="strong" class="max-sm:whitespace-normal">
                            {{ $line['name'] }}
                            <div class="text-xs font-normal text-zinc-500 dark:text-zinc-400">Impuesto: {{ Money::rate($line['tax_rate']) }} %</div>
                        </flux:table.cell>
                        <flux:table.cell align="end" class="max-sm:hidden">{{ $line['quantity'] }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $isReturn ? $item->remainingQuantity() : $this->document->money($item->remainingBase()) }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($isReturn)
                                <flux:input wire:model.live.debounce.400ms="amounts.{{ $item->id }}" type="number" min="0" :max="$item->remainingQuantity()" step="1" size="sm" class="min-w-24" placeholder="0" :aria-label="'Unidades devueltas de '.$line['name']" :disabled="$item->remainingQuantity() === 0" />
                            @else
                                <flux:input wire:model.live.debounce.400ms="amounts.{{ $item->id }}" type="number" min="0" :max="$isCharge ? null : $item->remainingBase()" step="0.01" size="sm" class="min-w-24" placeholder="0" :aria-label="'Importe de '.$line['name']" />
                            @endif
                            <flux:error :name="'amounts.'.$item->id" />
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        <x-totals :subtotal="$this->totals['subtotal']" :taxes="$this->totals['taxes']" :total="$this->totals['total']" :currency="$this->document->currency" />

        <div class="flex justify-end gap-2">
            <flux:button variant="ghost" :href="route('sales.show', $sale)" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Emitir nota de {{ $isCharge ? 'débito' : 'crédito' }}</flux:button>
        </div>
    </form>
</section>
