<?php

use App\Enums\Permission;
use App\Models\CashSession;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Cierre de caja')] class extends Component {
    #[Locked]
    public CashSession $session;

    public function boot(): void
    {
        $this->authorize(Permission::ManageSales->value);
    }

    public function mount(CashSession $session): void
    {
        $this->session = $session;

        if ($session->isOpen()) {
            $this->redirectRoute('cash.index', navigate: true);
        }
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header :title="'Cierre de caja n.º '.$session->id" :subtitle="'Caja '.sprintf('%03d-%05d', $session->branch, $session->terminal)">
        <div class="flex flex-wrap gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('cash.index')" wire:navigate>Caja</flux:button>
            <flux:button icon="printer" :href="route('cash.receipt', $session)" target="_blank">Resumen</flux:button>
        </div>
    </x-page-header>

    <dl class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-4">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Apertura</dt>
            <dd class="font-medium">{{ CashSession::date($session->opened_at) }}</dd>
            <dd>{{ $session->user->name }}</dd>
        </div>
        @if ($session->closed_at !== null)
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">Cierre</dt>
                <dd class="font-medium">{{ CashSession::date($session->closed_at) }}</dd>
                <dd>{{ $session->closer?->name }}</dd>
            </div>
        @endif
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Fondo inicial</dt>
            <dd class="font-medium">{{ $session->money($session->opening_amount) }}</dd>
        </div>
        @if ($session->note !== null)
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">Explicación</dt>
                <dd class="break-words font-medium">{{ $session->note }}</dd>
            </div>
        @endif
    </dl>

    <x-cash-counts :$session />

    <div class="space-y-3">
        <flux:heading size="lg" level="2">Movimientos</flux:heading>
        @if ($session->payments->contains(fn ($payment) => $payment->cancelled_at?->greaterThan($session->closed_at)))
            <flux:text>Algún pago se anuló después del cierre. El arqueo conserva lo que se contó entonces.</flux:text>
        @endif
        <x-cash-movements :$session />
    </div>
</section>
