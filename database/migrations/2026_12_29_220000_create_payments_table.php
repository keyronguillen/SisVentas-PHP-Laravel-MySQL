<?php

use App\Models\Sale;
use App\Support\BusinessSettings;
use App\Support\DocumentDraft;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lo que vale la venta después de anularla o de sus notas. */
    private const BALANCE = '(case when cancelled_at is null then total + adjustment else 0 end)';

    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->string('detail', 100)->nullable();
            // Negativo cuando se devuelve dinero al cliente.
            $table->decimal('amount', 18, 2);
            // Lo que quedaba por cobrar justo después.
            $table->decimal('balance', 18, 2);
            $table->timestamp('paid_at')->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::table('sales', function (Blueprint $table) {
            // Suma de sus pagos vigentes.
            $table->decimal('paid', 18, 2)->default(0);
            // Solo en las ventas a crédito.
            $table->date('due_on')->nullable()->index();
        });

        $this->movePayments();

        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn(['payment_method', 'payment_detail']));

        // Las ventas que ya tenían número pero no documento lo reciben con los datos de hoy.
        if (DB::table('sales')->whereNotNull('number')->exists()) {
            BusinessSettings::apply();
            Sale::query()->whereNotNull('number')->whereDoesntHave('documents')->with('items.product', 'customer', 'user', 'payments')
                ->eachById(fn (Sale $sale) => DocumentDraft::forSale($sale)->save(), 200);
        }
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable();
            $table->string('payment_detail', 100)->nullable();
        });

        // El modelo anterior solo admite un pago por venta: conserva el primero.
        foreach (['method', 'detail'] as $column) {
            DB::table('sales')->update(["payment_{$column}" => DB::raw("(select {$column} from payments where sale_id = sales.id order by id limit 1)")]);
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['due_on']);
            $table->dropColumn(['paid', 'due_on']);
        });
        Schema::dropIfExists('payments');
    }

    /**
     * Hasta ahora toda venta se cobraba al momento, y sus notas también: todas quedan saldadas.
     */
    private function movePayments(): void
    {
        $columns = ['sale_id', 'user_id', 'method', 'detail', 'amount', 'balance', 'paid_at'];
        $sales = fn () => DB::table('sales')->whereNotNull('payment_method');

        DB::table('payments')->insertUsing($columns, $sales()->where('total', '>', 0)
            ->select(['id', 'user_id', 'payment_method', 'payment_detail', 'total', DB::raw('0'), 'created_at']));
        DB::table('payments')->insertUsing($columns, $sales()->whereRaw('round('.self::BALANCE.' - total, 2) <> 0')
            ->select(['id', DB::raw('coalesce(cancelled_by, user_id)'), 'payment_method', DB::raw('null'), DB::raw(self::BALANCE.' - total'), DB::raw('0'), DB::raw('coalesce(cancelled_at, updated_at)')]));
        DB::table('sales')->update(['paid' => DB::raw(self::BALANCE)]);
    }
};
