@if (App\Models\CashSession::current() === null)
    <flux:text size="sm">La caja está cerrada: lo que cobres no entrará en ningún arqueo. <flux:link :href="route('cash.index')" wire:navigate>Abrir caja</flux:link></flux:text>
@endif
