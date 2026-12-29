<?php

namespace App\Support;

use Illuminate\Support\Number;

/**
 * Cálculos con importes en texto decimal, para no arrastrar errores de coma flotante.
 */
class Money
{
    /**
     * Importe de una línea. El descuento es un importe y nunca la deja en negativo.
     *
     * @param  numeric-string  $price
     * @param  numeric-string  $discount
     * @return numeric-string
     */
    public static function line(int $quantity, string $price, string $discount = '0'): string
    {
        $total = bcsub(bcmul((string) $quantity, $price, 2), $discount, 2);

        return bccomp($total, '0', 2) < 0 ? '0.00' : $total;
    }

    /**
     * @param  numeric-string  $a
     * @param  numeric-string  $b
     * @return numeric-string
     */
    public static function min(string $a, string $b): string
    {
        return bccomp($a, $b, 2) <= 0 ? $a : $b;
    }

    /**
     * Impuesto de un importe, redondeado al céntimo.
     *
     * @param  numeric-string  $base
     * @param  numeric-string  $rate
     * @return numeric-string
     */
    public static function tax(string $base, string $rate): string
    {
        // Sumar medio céntimo y truncar redondea hacia arriba desde 0,005.
        return bcadd(bcdiv(bcmul($base, $rate, 4), '100', 6), '0.005', 2);
    }

    /**
     * Suma líneas que ya llevan su propio impuesto redondeado.
     *
     * @param  iterable<array{base: numeric-string, tax_rate: numeric-string, tax: numeric-string}>  $lines
     * @return array{subtotal: numeric-string, tax: numeric-string, total: numeric-string, taxes: list<array{rate: numeric-string, tax: numeric-string}>}
     */
    public static function sum(iterable $lines): array
    {
        $subtotal = $tax = '0.00';
        $taxes = [];

        foreach ($lines as $line) {
            $subtotal = bcadd($subtotal, $line['base'], 2);
            $tax = bcadd($tax, $line['tax'], 2);
            $rate = bcadd($line['tax_rate'], '0', 2);
            $taxes["r{$rate}"] = ['rate' => $rate, 'tax' => bcadd($taxes["r{$rate}"]['tax'] ?? '0', $line['tax'], 2)];
        }

        usort($taxes, fn (array $a, array $b): int => bccomp($b['rate'], $a['rate'], 2));

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => bcadd($subtotal, $tax, 2), 'taxes' => $taxes];
    }

    /**
     * Suma las líneas y añade un mismo impuesto a todas, redondeado al céntimo.
     *
     * @param  iterable<array{quantity: int, price: numeric-string, discount?: numeric-string}>  $lines
     * @param  numeric-string  $taxRate  Porcentaje, por ejemplo "13" o "18.5".
     * @return array{subtotal: numeric-string, tax: numeric-string, total: numeric-string}
     */
    public static function totals(iterable $lines, string $taxRate): array
    {
        $subtotal = '0.00';

        foreach ($lines as $line) {
            $subtotal = bcadd($subtotal, self::line($line['quantity'], $line['price'], $line['discount'] ?? '0'), 2);
        }

        $tax = self::tax($subtotal, $taxRate);

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => bcadd($subtotal, $tax, 2)];
    }

    /**
     * Porcentaje sin ceros sobrantes: "13.00" se muestra como "13".
     */
    public static function rate(string $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 2, ',', ''), '0'), ',');
    }

    public static function format(string $amount, ?string $currency = null): string
    {
        return (string) Number::currency((float) $amount, $currency ?? config()->string('sisventas.currency'), app()->getLocale());
    }
}
