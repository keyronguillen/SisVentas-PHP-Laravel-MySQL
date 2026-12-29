<?php

namespace App\Console\Commands;

use App\Actions\Demo\LoadDemoData;
use App\Enums\Role;
use App\Models\User;
use App\Support\BusinessSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('demo:cargar')]
#[Description('Carga artículos, clientes, compras y ventas de ejemplo de los últimos 90 días')]
class LoadDemo extends Command
{
    public function handle(LoadDemoData $load): int
    {
        $user = User::query()->where('role', Role::Admin)->where('is_active', true)->orderBy('id')->first();

        if ($user === null) {
            $this->error('No hay ningún administrador activo. Créalo con: php artisan db:seed');

            return self::FAILURE;
        }

        BusinessSettings::apply();
        $this->line('Creando 90 días de actividad, tarda unos segundos...');

        try {
            $result = $load->handle($user);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Listo: {$result['products']} artículos, {$result['purchases']} compras y {$result['sales']} ventas de ejemplo.");
        $this->line('Para quitarlos: php artisan demo:borrar');

        return self::SUCCESS;
    }
}
