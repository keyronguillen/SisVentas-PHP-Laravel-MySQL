<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // La salida, o entrada, de efectivo que se anotó en la caja.
            $table->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 20);
            $table->string('detail', 100)->nullable();
            // Negativo cuando el proveedor devuelve dinero.
            $table->decimal('amount', 18, 2);
            $table->timestamp('paid_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->decimal('paid', 18, 2)->default(0);
            // Solo en las compras a crédito.
            $table->date('due_on')->nullable()->index();
        });

        // Las anteriores se dan por pagadas: no se sabía cómo ni cuándo.
        DB::table('purchases')->whereNull('cancelled_at')->update(['paid' => DB::raw('total')]);
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex(['due_on']);
            $table->dropColumn(['paid', 'due_on']);
        });
        Schema::dropIfExists('purchase_payments');
    }
};
