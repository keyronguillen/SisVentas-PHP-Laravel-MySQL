<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Las fotos van en la base para que las copias de seguridad las incluyan, y en su propia
        // tabla para que los listados de artículos no las carguen.
        Schema::create('product_photos', function (Blueprint $table) {
            $table->foreignId('product_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('hash', 16);
            $table->binary('data');
        });

        // En MySQL "binary" crea un BLOB, que solo admite 64 KB.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE product_photos MODIFY data MEDIUMBLOB NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_photos');
    }
};
