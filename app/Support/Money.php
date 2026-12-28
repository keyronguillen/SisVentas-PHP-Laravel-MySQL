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
     * Suma las líneas y añade el impuesto, redondeado al céntimo.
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

        // Sumar medio céntimo y truncar redondea hacia arriba desde 0,005.
        $tax = bcadd(bcdiv(bcmul($subtotal, $taxRate, 4), '100', 6), '0.005', 2);

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => bcadd($subtotal, $tax, 2)];
    }

    /**
     * Porcentaje sin ceros sobrantes: "13.00" se muestra como "13".
     */
    public static function rate(string $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 2, ',', ''), '0'), ',');
    }

    public static function format(string $amount): string
    {
        return (string) Number::currency((float) $amount, config()->string('sisventas.currency'), app()->getLocale());
    }
}
