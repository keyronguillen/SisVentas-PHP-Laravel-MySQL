<?php

use App\Enums\Permission;
use App\Support\BusinessReport;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Inicio')] class extends Component {
    public const PERIODS = [7, 30, 90];

    #[Url(as: 'dias', except: '30')]
    public string $days = '30';

    /**
     * Cada rol consulta solo las cifras de los módulos que usa.
     *
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $days = (int) $this->days;
        $days = in_array($days, self::PERIODS, true) ? $days : 30;
        $report = new BusinessReport($days);
        $role = auth()->user()->role;

        return [
            'period' => $days,
            'sales' => $role->allows(Permission::ManageSales) ? [
                ...$report->sales(),
                'daily' => $report->dailySales(),
                'top' => $report->topProducts(),
            ] : null,
            'purchases' => $role->allows(Permission::ManagePurchases) ? [
                ...$report->purchases(),
                'daily' => $report->dailyPurchases(),
            ] : null,
            'lowStock' => $role->allows(Permission::ManageCatalog) ? $report->lowStock() : null,
            'lowStockCount' => $role->allows(Permission::ManageCatalog) ? $report->lowStockCount() : 0,
        ];
    }
}; ?>

<section class="w-full space-y-6">
    <x-page-header :title="'Hola, '.auth()->user()->name" :subtitle="'Tu rol: '.auth()->user()->role->label()">
        @if ($sales !== null)
            <flux:button variant="primary" icon="plus" :href="route('sales.create')" wire:navigate>Nueva venta</flux:button>
        @else
            <flux:button variant="primary" icon="plus" :href="route('purchases.create')" wire:navigate>Nueva compra</flux:button>
        @endif
    </x-page-header>

    <flux:select wire:model.live="days" aria-label="Periodo" class="max-w-48">
        @foreach ($this::PERIODS as $option)
            <flux:select.option :value="$option">Últimos {{ $option }} días</flux:select.option>
        @endforeach
    </flux:select>

    <div class="space-y-6 transition-opacity" wire:loading.class="opacity-50" wire:target="days">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @if ($sales !== null)
                <x-stat-tile label="Vendido" :value="Money::format($sales['total'])">
                    @if ($sales['change'] === null)
                        Sin ventas en el periodo anterior
                    @else
                        <span @class(['font-medium', 'text-green-700 dark:text-green-400' => $sales['change'] > 0, 'text-red-700 dark:text-red-400' => $sales['change'] < 0])>{{ $sales['change'] > 0 ? '▲ +' : ($sales['change'] < 0 ? '▼ −' : '') }}{{ number_format(abs($sales['change']), 0, ',', '.') }} %</span>
                        frente a los {{ $period }} días anteriores
                    @endif
                </x-stat-tile>
                <x-stat-tile label="Ventas" :value="number_format($sales['count'], 0, ',', '.')">Sin contar las anuladas</x-stat-tile>
                <x-stat-tile label="Promedio por venta" :value="Money::format($sales['average'])" />
            @endif
            @if ($purchases !== null)
                <x-stat-tile label="Comprado" :value="Money::format($purchases['total'])">
                    {{ $purchases['count'] }} {{ $purchases['count'] === 1 ? 'compra' : 'compras' }}
                </x-stat-tile>
            @endif
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-2">
            @if ($sales !== null)
                <x-daily-chart wire:key="sales-{{ $period }}" title="Ventas por día" :days="$sales['daily']" color="bg-chart-sales" empty="Sin ventas en este periodo." />
            @endif

            @if ($purchases !== null)
                <x-daily-chart wire:key="purchases-{{ $period }}" title="Compras por día" :days="$purchases['daily']" color="bg-chart-purchases" empty="Sin compras en este periodo." />
            @endif

            @if ($sales !== null)
                <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:heading level="2">Artículos más vendidos</flux:heading>
                    <flux:text size="sm">Unidades e importe antes de impuesto</flux:text>
                    @forelse ($sales['top'] as $product)
                        <div class="mt-4 text-sm">
                            <div class="flex justify-between gap-4">
                                <span class="min-w-0 truncate" title="{{ $product['name'] }}">{{ $product['name'] }}</span>
                                <span class="shrink-0 tabular-nums"><strong class="font-semibold">{{ number_format($product['units'], 0, ',', '.') }}</strong> <span class="text-zinc-500 dark:text-zinc-400">· {{ Money::format($product['amount']) }}</span></span>
                            </div>
                            <div class="mt-1 h-2 rounded-e bg-chart-sales" style="width: {{ $product['units'] / $sales['top'][0]['units'] * 100 }}%"></div>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">Sin ventas en este periodo.</p>
                    @endforelse
                </div>
            @endif

            @if ($lowStock !== null)
                <div class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:heading level="2">Por reponer</flux:heading>
                    <flux:text size="sm">Artículos activos con {{ config('sisventas.low_stock') }} unidades o menos, ahora mismo</flux:text>
                    <ul class="mt-2 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                        @forelse ($lowStock as $product)
                            <li class="flex items-center justify-between gap-4 py-2">
                                <span class="min-w-0 truncate" title="{{ $product->name }}">{{ $product->name }}</span>
                                <flux:badge size="sm" :color="$product->stock === 0 ? 'red' : 'amber'" class="shrink-0">{{ $product->stock === 0 ? 'Agotado' : 'Stock: '.$product->stock }}</flux:badge>
                            </li>
                        @empty
                            <li class="py-8 text-center text-zinc-500 dark:text-zinc-400">Nada que reponer.</li>
                        @endforelse
                    </ul>
                    @if ($lowStockCount > $lowStock->count())
                        <flux:text size="sm">Y {{ $lowStockCount - $lowStock->count() }} más.</flux:text>
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>
