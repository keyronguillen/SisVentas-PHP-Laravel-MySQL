<?php

namespace App\Support;

use Illuminate\Support\Number;

/**
 * Cálculos con importes en texto decimal, para no arrastrar errores de coma flotante.
 */
class Money
{
    /**
     * @param  numeric-string  $price
     * @return numeric-string
     */
    public static function line(int $quantity, string $price): string
    {
        return bcmul((string) $quantity, $price, 2);
    }

    /**
     * Suma las líneas y añade el impuesto, redondeado al céntimo.
     *
     * @param  iterable<array{quantity: int, price: numeric-string}>  $lines
     * @param  numeric-string  $taxRate  Porcentaje, por ejemplo "13" o "18.5".
     * @return array{subtotal: numeric-string, tax: numeric-string, total: numeric-string}
     */
    public static function totals(iterable $lines, string $taxRate): array
    {
        $subtotal = '0.00';

        foreach ($lines as $line) {
            $subtotal = bcadd($subtotal, self::line($line['quantity'], $line['price']), 2);
        }

        // Sumar medio céntimo y truncar redondea hacia arriba desde 0,005.
        $tax = bcadd(bcdiv(bcmul($subtotal, $taxRate, 4), '100', 6), '0.005', 2);

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => bcadd($subtotal, $tax, 2)];
    }

    public static function format(string $amount): string
    {
        return (string) Number::currency((float) $amount, config()->string('sisventas.currency'), app()->getLocale());
    }
}
