<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Señala qué filas creó demo:cargar, para que demo:borrar no toque ninguna otra.
        Schema::create('demo_records', function (Blueprint $table) {
            $table->string('table_name', 30);
            $table->unsignedBigInteger('record_id');

            $table->primary(['table_name', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_records');
    }
};
