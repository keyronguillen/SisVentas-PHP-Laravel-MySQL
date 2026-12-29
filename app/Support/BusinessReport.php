<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cifras del panel para los últimos días, hoy incluido, según la zona horaria del negocio.
 * Las operaciones anuladas nunca cuentan, y las notas de crédito y débito ajustan el día de su venta.
 */
class BusinessReport
{
    private readonly CarbonImmutable $now;

    private readonly CarbonImmutable $from;

    public function __construct(private readonly int $days)
    {
        $this->now = CarbonImmutable::now(config()->string('sisventas.timezone'));
        $this->from = $this->now->startOfDay()->subDays($days - 1);
    }

    /**
     * @return array{total: numeric-string, count: int, average: numeric-string, change: int|null}
     */
    public function sales(): array
    {
        $current = $this->salesBetween($this->from, $this->now);
        // El periodo anterior termina a esta misma hora, para comparar tramos iguales.
        $previous = $this->salesBetween($this->from->subDays($this->days), $this->now->subDays($this->days));

        $total = $this->decimal($current->sum(DB::raw('total + adjustment')));
        $count = $current->count();

        return [
            'total' => $total,
            'count' => $count,
            'average' => $count === 0 ? '0.00' : bcadd(bcdiv($total, (string) $count, 4), '0.005', 2),
            'change' => $this->change($total, $this->decimal($previous->sum(DB::raw('total + adjustment')))),
        ];
    }

    /**
     * @return array{total: numeric-string, count: int}
     */
    public function purchases(): array
    {
        $purchases = $this->purchasesInPeriod();

        return ['total' => $this->decimal($purchases->sum('total')), 'count' => $purchases->count()];
    }

    /**
     * @return list<array{date: CarbonImmutable, total: numeric-string}>
     */
    public function dailySales(): array
    {
        // Se agrupa por minuto y el día se decide aquí: así vale cualquier zona horaria
        // sin depender de las tablas de zonas de MySQL.
        $rows = $this->salesBetween($this->from, $this->now)
            ->toBase()
            ->selectRaw('substr(created_at, 1, 16) as moment, sum(total + adjustment) as total')
            ->groupByRaw('substr(created_at, 1, 16)')
            ->pluck('total', 'moment');

        $totals = [];

        foreach ($rows as $moment => $total) {
            $day = CarbonImmutable::parse((string) $moment, 'UTC')->setTimezone($this->now->getTimezone())->toDateString();
            $totals[$day] = bcadd($totals[$day] ?? '0', $this->decimal($total), 2);
        }

        return $this->fillDays($totals);
    }

    /**
     * @return list<array{date: CarbonImmutable, total: numeric-string}>
     */
    public function dailyPurchases(): array
    {
        $totals = [];

        foreach ($this->purchasesInPeriod()->toBase()->selectRaw('purchased_on, sum(total) as total')->groupBy('purchased_on')->pluck('total', 'purchased_on') as $day => $total) {
            $totals[substr((string) $day, 0, 10)] = $this->decimal($total);
        }

        return $this->fillDays($totals);
    }

    /**
     * Artículos con más unidades vendidas.
     *
     * @return list<array{name: string, units: int, amount: numeric-string}>
     */
    public function topProducts(int $limit = 5): array
    {
        $rows = SaleItem::query()
            ->toBase()
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->whereIn('sale_id', $this->salesBetween($this->from, $this->now)->select('id'))
            ->groupBy('products.id', 'products.name')
            ->select('products.name', DB::raw('sum(quantity - returned) as units'), DB::raw('sum(quantity * unit_price - discount + base_adjustment) as amount'))
            ->havingRaw('sum(quantity - returned) > 0')
            ->orderByDesc('units')
            ->orderBy('products.name')
            ->limit($limit)
            ->get();

        $products = [];

        foreach ($rows as $row) {
            $products[] = ['name' => (string) $row->name, 'units' => (int) $row->units, 'amount' => $this->decimal($row->amount)];
        }

        return $products;
    }

    /**
     * Artículos activos que conviene reponer, primero los agotados.
     *
     * @return Collection<int, Product>
     */
    public function lowStock(int $limit = 8): Collection
    {
        return $this->lowStockQuery()->orderBy('stock')->orderBy('name')->limit($limit)->get();
    }

    public function lowStockCount(): int
    {
        return $this->lowStockQuery()->count();
    }

    /**
     * @return Builder<Product>
     */
    private function lowStockQuery(): Builder
    {
        return Product::query()->where('is_active', true)->where('stock', '<=', (int) config('sisventas.low_stock'));
    }

    /**
     * @return Builder<Sale>
     */
    private function salesBetween(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Sale::query()->whereNull('cancelled_at')->whereBetween('created_at', [$from->utc(), $to->utc()]);
    }

    /**
     * @return Builder<Purchase>
     */
    private function purchasesInPeriod(): Builder
    {
        return Purchase::query()
            ->whereNull('cancelled_at')
            ->whereDate('purchased_on', '>=', $this->from->toDateString())
            ->whereDate('purchased_on', '<=', $this->now->toDateString());
    }

    /**
     * Un elemento por día, también los días sin movimientos.
     *
     * @param  array<string, numeric-string>  $totals
     * @return list<array{date: CarbonImmutable, total: numeric-string}>
     */
    private function fillDays(array $totals): array
    {
        $days = [];

        for ($i = 0; $i < $this->days; $i++) {
            $date = $this->from->addDays($i);
            $days[] = ['date' => $date, 'total' => $totals[$date->toDateString()] ?? '0.00'];
        }

        return $days;
    }

    /**
     * Variación en porcentaje, o null si antes no hubo nada con qué comparar.
     *
     * @param  numeric-string  $current
     * @param  numeric-string  $previous
     */
    private function change(string $current, string $previous): ?int
    {
        return bccomp($previous, '0', 2) === 0 ? null : (int) round(((float) $current / (float) $previous - 1) * 100);
    }

    /**
     * SQLite devuelve las sumas como números y MySQL como texto.
     *
     * @return numeric-string
     */
    private function decimal(mixed $value): string
    {
        return is_string($value) && is_numeric($value) ? bcadd($value, '0', 2) : number_format(is_numeric($value) ? (float) $value : 0, 2, '.', '');
    }
}
