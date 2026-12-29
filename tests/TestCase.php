<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas no necesitan el CSS ni el JS compilados.
        $this->withoutVite();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Deshace esa migración y todas las posteriores.
     */
    protected function rollBackTo(string $migration): void
    {
        $later = array_filter(glob(database_path('migrations/*.php')) ?: [], fn (string $file): bool => basename($file, '.php') >= $migration);

        Artisan::call('migrate:rollback', ['--step' => count($later)]);
    }
}
