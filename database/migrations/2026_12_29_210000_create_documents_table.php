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
    public function up(): void
    {
        // Una fila por comprobante emitido. Nunca se modifica: los errores se corrigen con notas.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->unsignedSmallInteger('branch');
            $table->unsignedMediumInteger('terminal');
            $table->unsignedBigInteger('number');
            $table->char('currency', 3);
            $table->decimal('subtotal', 18, 2);
            $table->decimal('tax', 18, 2);
            $table->decimal('total', 18, 2);
            // Copia en JSON de emisor, cliente y líneas. Como texto: MySQL reordena las columnas json.
            $table->longText('content');
            $table->char('hash', 64);
            $table->timestamp('issued_at');

            $table->unique(['type', 'branch', 'terminal', 'number']);
        });

        Schema::table('sales', function (Blueprint $table) {
            // Cargos menos créditos de sus notas, con impuesto.
            $table->decimal('adjustment', 18, 2)->default(0);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->unsignedInteger('returned')->default(0);
            $table->decimal('base_adjustment', 18, 2)->default(0);
            $table->decimal('tax_adjustment', 18, 2)->default(0);
        });

        // Las ventas que ya tenían número reciben su documento con los datos de hoy.
        if (DB::table('sales')->whereNotNull('number')->exists()) {
            BusinessSettings::apply();
            Sale::query()->whereNotNull('number')->with('items.product', 'customer', 'user')
                ->eachById(fn (Sale $sale) => DocumentDraft::forSale($sale)->save(), 200);
        }
    }

    public function down(): void
    {
        DB::table('receipt_sequences')->whereIn('receipt_type', ['credit_note', 'debit_note'])->delete();
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn(['returned', 'base_adjustment', 'tax_adjustment']));
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('adjustment'));
        Schema::dropIfExists('documents');
    }
};
