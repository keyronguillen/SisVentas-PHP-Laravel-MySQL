<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un turno de caja, desde que se abre hasta que se cuenta y se cierra.
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('branch');
            $table->unsignedMediumInteger('terminal');
            // "sucursal-caja" mientras está abierta y nulo al cerrar: impide abrir dos a la vez.
            $table->string('open_place', 20)->nullable()->unique();
            $table->char('currency', 3);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('opening_amount', 18, 2);
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable()->index();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('note', 255)->nullable();
        });

        // Efectivo que entra o sale sin ser de una venta. Negativo si sale.
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->string('reason', 180);
            $table->timestamp('created_at');
        });

        // Lo que debía haber y lo que se contó de cada forma de pago al cerrar.
        Schema::create('cash_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);
            $table->decimal('expected', 18, 2);
            $table->decimal('counted', 18, 2);

            $table->unique(['cash_session_id', 'method']);
        });

        Schema::table('payments', function (Blueprint $table) {
            // Nulo si se anotó con la caja cerrada.
            $table->foreignId('cash_session_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('cash_session_id'));
        Schema::dropIfExists('cash_counts');
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};
