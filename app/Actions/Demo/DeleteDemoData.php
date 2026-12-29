<?php

namespace App\Actions\Demo;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Borra lo que creó LoadDemoData y las operaciones hechas solo con artículos de ejemplo.
 * Lo que dependa de un dato real se conserva.
 */
class DeleteDemoData
{
    /** Tablas con registros de ejemplo y las columnas que pueden apuntar a ellos. */
    private const REFERENCES = [
        'products' => [['sale_items', 'product_id'], ['purchase_items', 'product_id']],
        'customers' => [['sales', 'customer_id']],
        'suppliers' => [['purchases', 'supplier_id']],
        'categories' => [['products', 'category_id']],
    ];

    /**
     * @return array{sales: int, purchases: int}
     */
    public function preview(): array
    {
        return ['sales' => $this->onlyDemo(Sale::query())->count(), 'purchases' => $this->onlyDemo(Purchase::query())->count()];
    }

    /**
     * @return array{sales: int, purchases: int, kept: int}
     */
    public function handle(): array
    {
        $result = DB::transaction(function (): array {
            // Es la única forma de borrar documentos, y solo los de ventas de ejemplo.
            foreach ($this->onlyDemo(Sale::query())->pluck('id')->chunk(500) as $chunk) {
                DB::table('documents')->whereIn('sale_id', $chunk)->delete();
            }

            // Sus líneas se borran en cascada.
            $sales = $this->delete($this->onlyDemo(Sale::query()));
            $purchases = $this->delete($this->onlyDemo(Purchase::query()));
            $kept = 0;

            foreach (self::REFERENCES as $table => $references) {
                $query = DB::table($table)->whereIn('id', $this->ids($table));

                foreach ($references as [$other, $column]) {
                    $query->whereNotExists(fn ($sub) => $sub->from($other)->whereColumn("{$other}.{$column}", "{$table}.id"));
                }

                $query->delete();
                $kept += DB::table($table)->whereIn('id', $this->ids($table))->count();
            }

            // Un artículo de ejemplo que sigue en una operación real ya no debe poder venderse.
            Product::query()->whereIn('id', $this->ids('products'))->update(['is_active' => false]);
            DB::table('demo_records')->delete();

            return compact('sales', 'purchases', 'kept');
        });

        $this->restartNumbering();

        return $result;
    }

    /**
     * Operaciones con artículos de ejemplo y ninguno real.
     *
     * @template TModel of Sale|Purchase
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function onlyDemo(Builder $query): Builder
    {
        return $query
            ->whereHas('items', fn ($items) => $items->whereIn('product_id', $this->ids('products')))
            ->whereDoesntHave('items', fn ($items) => $items->whereNotIn('product_id', $this->ids('products')));
    }

    /**
     * MySQL no permite borrar de una tabla que la propia condición consulta: primero los ids.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function delete(Builder $query): int
    {
        $ids = $query->pluck('id');

        foreach ($ids->chunk(500) as $chunk) {
            $query->getModel()->newQuery()->whereKey($chunk)->delete();
        }

        return $ids->count();
    }

    /**
     * @return \Illuminate\Database\Query\Builder
     */
    private function ids(string $table)
    {
        return DB::table('demo_records')->select('record_id')->where('table_name', $table);
    }

    /**
     * La próxima venta sigue a la última que quede, o vuelve a ser la número 1.
     */
    private function restartNumbering(): void
    {
        DB::transaction(function (): void {
            DB::table('receipt_sequences')->delete();
            DB::table('receipt_sequences')->insertUsing(
                ['receipt_type', 'branch', 'terminal', 'last_number'],
                DB::table('documents')->groupBy('type', 'branch', 'terminal')
                    ->select(['type', 'branch', 'terminal', DB::raw('max(number)')]),
            );
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['documents', 'payments', 'sales', 'sale_items', 'purchases', 'purchase_items', ...array_keys(self::REFERENCES)] as $table) {
            DB::statement("ALTER TABLE {$table} AUTO_INCREMENT = 1");
        }
    }
}
