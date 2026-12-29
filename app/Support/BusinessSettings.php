<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ajustes que el administrador cambia desde la aplicación. Sustituyen a los valores
 * del mismo nombre en config/sisventas.php, de donde los lee el resto del código.
 */
class BusinessSettings
{
    public const NAMES = [
        'business_name', 'currency', 'tax_rate', 'timezone', 'paper', 'low_stock',
        'country', 'legal_name', 'document_type', 'document_number', 'economic_activity',
        'postal_code', 'address', 'phone', 'email', 'branch', 'terminal',
    ];

    public static function apply(): void
    {
        foreach (self::stored() as $name => $value) {
            config(["sisventas.{$name}" => $value]);
        }
    }

    /**
     * @param  array<value-of<self::NAMES>, string>  $values
     */
    public static function save(array $values): void
    {
        DB::table('settings')->upsert(
            array_map(fn (string $name, string $value): array => compact('name', 'value'), array_keys($values), $values),
            'name',
        );
        self::apply();
    }

    /**
     * @return array<string, string>
     */
    private static function stored(): array
    {
        try {
            /** @var array<string, string> */
            return DB::table('settings')->whereIn('name', self::NAMES)->pluck('value', 'name')->all();
        } catch (QueryException $exception) {
            // Recién actualizado y sin migrar, valen los de config. Cualquier otro fallo debe
            // verse: seguir con un impuesto equivocado sería peor.
            if (Schema::hasTable('settings')) {
                throw $exception;
            }

            return [];
        }
    }
}
