<?php

namespace App\Console\Commands;

use App\Actions\Demo\DeleteDemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:borrar {--si : No pedir confirmación}')]
#[Description('Borra los datos de ejemplo sin tocar los tuyos')]
class DeleteDemo extends Command
{
    public function handle(DeleteDemoData $delete): int
    {
        if (DB::table('demo_records')->doesntExist()) {
            $this->info('No hay datos de ejemplo.');

            return self::SUCCESS;
        }

        $preview = $delete->preview();
        $this->line("Se borrarán el catálogo de ejemplo, {$preview['sales']} ventas y {$preview['purchases']} compras.");
        $this->line('Incluye las que hayas hecho tú solo con artículos de ejemplo. Lo demás se conserva.');

        if (! $this->option('si') && ! $this->confirm('¿Continuar? No se puede deshacer.')) {
            $this->line('Cancelado. No se ha borrado nada.');

            return self::FAILURE;
        }

        $result = $delete->handle();
        $this->info("Borradas {$result['sales']} ventas y {$result['purchases']} compras de ejemplo.");

        if ($result['kept'] > 0) {
            $this->warn("Se conservan {$result['kept']} registros de ejemplo porque los usa algún dato tuyo. Sus artículos quedan desactivados.");
        }

        return self::SUCCESS;
    }
}
