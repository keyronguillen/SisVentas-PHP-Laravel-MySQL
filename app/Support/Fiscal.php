<?php

namespace App\Support;

use Closure;

/**
 * Listas y formatos del país elegido en Ajustes, definidos en config/fiscal.php.
 */
class Fiscal
{
    public static function country(): string
    {
        return config()->string('sisventas.country');
    }

    public static function hasRules(?string $country = null): bool
    {
        return self::rules($country) !== [];
    }

    /**
     * @return array<string, string>
     */
    public static function countries(): array
    {
        /** @var array<string, array{name: string}> $countries */
        $countries = config('fiscal.countries');

        return array_map(fn (array $country): string => $country['name'], $countries);
    }

    /**
     * @return array<string, string>
     */
    public static function documentTypes(?string $country = null): array
    {
        return self::options('document_types', $country);
    }

    /**
     * @return array<string, string>
     */
    public static function paymentMethods(): array
    {
        return self::options('payment_methods');
    }

    /**
     * Tarifas del país, o ninguna si allí el porcentaje se escribe a mano.
     *
     * @return array<string, array{string, numeric-string}>
     */
    public static function taxes(): array
    {
        // PHP convierte claves como "10" en números.
        /** @var array<string, array{string, numeric-string}> */
        return self::rules()['taxes'] ?? [];
    }

    /**
     * Código de la tarifa con ese porcentaje, si solo hay una.
     */
    public static function taxCode(string $rate): ?string
    {
        $codes = array_keys(array_filter(self::taxes(), fn (array $tax): bool => (float) $tax[1] === (float) $rate));

        return count($codes) === 1 ? (string) $codes[0] : null;
    }

    public static function fiscalCodeLabel(): string
    {
        return self::rules()['fiscal_code'][0] ?? 'Código fiscal';
    }

    /**
     * Nombre de una opción guardada, aunque el país actual ya no la ofrezca.
     */
    public static function label(string $list, string $key): string
    {
        $options = self::options($list) + config()->array("sisventas.{$list}");

        foreach (array_keys(self::countries()) as $country) {
            $options += self::options($list, $country);
        }

        return $options[$key] ?? $key;
    }

    /**
     * Quita guiones y espacios donde el país exige el número seguido.
     */
    public static function cleanDocument(string $number, ?string $country = null): string
    {
        return self::hasRules($country) ? strtoupper((string) preg_replace('/[\s-]+/', '', $number)) : trim($number);
    }

    /**
     * Regla de validación del formato del país; sin reglas propias, todo vale.
     *
     * @return Closure(string, mixed, Closure): void
     */
    public static function documentRule(string $type, ?string $country = null): Closure
    {
        return self::format(self::rules($country)['document_formats'][$type] ?? null);
    }

    /**
     * @return Closure(string, mixed, Closure): void
     */
    public static function fiscalCodeRule(): Closure
    {
        return self::format(array_slice(self::rules()['fiscal_code'] ?? [], 1));
    }

    /**
     * @param  'economic_activity'|'postal_code'  $field
     * @return Closure(string, mixed, Closure): void
     */
    public static function rule(string $field, ?string $country = null): Closure
    {
        return self::format(self::rules($country)[$field] ?? null);
    }

    /**
     * @return Closure(string, mixed, Closure): void
     */
    private static function format(mixed $format): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($format): void {
            if (is_array($format) && $format !== [] && preg_match($format[0], (string) $value) !== 1) {
                $fail($format[1]);
            }
        };
    }

    /**
     * @return array<string, string>
     */
    private static function options(string $list, ?string $country = null): array
    {
        /** @var array<string, string> */
        return self::rules($country)[$list] ?? config("sisventas.{$list}");
    }

    /**
     * @return array<string, mixed>
     */
    private static function rules(?string $country = null): array
    {
        /** @var array<string, mixed> */
        return config('fiscal.countries')[$country ?? self::country()] ?? [];
    }
}
