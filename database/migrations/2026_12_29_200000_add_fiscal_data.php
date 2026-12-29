<?php

use App\Support\Money;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('value')->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('unit', 10)->default('unit');
            // Código del catálogo de bienes del país. En Costa Rica, el CABYS.
            $table->string('fiscal_code', 20)->nullable()->index();
            // Sin valor, el artículo usa el impuesto general de Ajustes.
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->string('tax_code', 10)->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('economic_activity', 10)->nullable();
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->string('tax_code', 10)->nullable();
            $table->decimal('tax', 18, 2)->default(0);
        });

        Schema::table('sales', function (Blueprint $table) {
            // Las ventas anteriores se quedan sin forma de pago ni número.
            $table->string('payment_method', 20)->nullable();
            $table->string('payment_detail', 100)->nullable();
            $table->unsignedSmallInteger('branch')->nullable();
            $table->unsignedMediumInteger('terminal')->nullable();
            $table->unsignedBigInteger('number')->nullable();

            $table->unique(['receipt_type', 'branch', 'terminal', 'number']);
        });

        // Último número dado a cada comprobante, sin saltos aunque haya ventas simultáneas.
        Schema::create('receipt_sequences', function (Blueprint $table) {
            $table->string('receipt_type', 20);
            $table->unsignedSmallInteger('branch');
            $table->unsignedMediumInteger('terminal');
            $table->unsignedBigInteger('last_number');

            $table->primary(['receipt_type', 'branch', 'terminal']);
        });

        $this->moveTaxToItems();

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('tax_rate');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('tax_rate', 5, 2)->default(0);
        });

        // Una venta con varios impuestos no cabe en el modelo anterior: conserva el mayor.
        DB::table('sales')->update(['tax_rate' => DB::raw('coalesce((select max(tax_rate) from sale_items where sale_id = sales.id), 0)')]);

        Schema::dropIfExists('receipt_sequences');
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(['receipt_type', 'branch', 'terminal', 'number']);
            $table->dropColumn(['payment_method', 'payment_detail', 'branch', 'terminal', 'number']);
        });
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn(['tax_rate', 'tax_code', 'tax']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('economic_activity'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['fiscal_code']);
            $table->dropColumn(['unit', 'fiscal_code', 'tax_rate', 'tax_code']);
        });
    }

    /**
     * Reparte el impuesto de cada venta entre sus líneas sin cambiar su total: a cada una le
     * toca lo que aumenta el impuesto acumulado, así los redondeos suman lo ya cobrado.
     */
    private function moveTaxToItems(): void
    {
        // SQLite devuelve los decimales como números y MySQL como texto.
        $decimal = fn (mixed $value): string => is_string($value) && is_numeric($value) ? $value : number_format(is_numeric($value) ? (float) $value : 0, 2, '.', '');

        DB::table('sales')->where('tax_rate', '>', 0)->select(['id', 'tax_rate'])->chunkById(200, function ($sales) use ($decimal): void {
            $items = DB::table('sale_items')->whereIn('sale_id', $sales->pluck('id'))->orderBy('id')->get()->groupBy('sale_id');

            foreach ($sales as $sale) {
                $base = $assigned = '0.00';

                foreach ($items->get($sale->id, []) as $item) {
                    $base = bcadd($base, Money::line((int) $item->quantity, $decimal($item->unit_price), $decimal($item->discount)), 2);
                    $tax = bcsub(Money::tax($base, $decimal($sale->tax_rate)), $assigned, 2);
                    $assigned = bcadd($assigned, $tax, 2);

                    DB::table('sale_items')->where('id', $item->id)->update(['tax_rate' => $sale->tax_rate, 'tax' => $tax]);
                }
            }
        });
    }
};
