<?php

namespace App\Support;

/**
 * Escala de un eje que empieza en cero y avanza en pasos redondos.
 */
class ChartScale
{
    /**
     * @return non-empty-list<float>
     */
    public static function ticks(float $max): array
    {
        if ($max <= 0) {
            return [0.0];
        }

        $power = 10 ** floor(log10($max / 4));
        $step = $power;

        foreach ([1, 2, 5, 10] as $factor) {
            $step = $factor * $power;

            if ($step * 4 >= $max) {
                break;
            }
        }

        $ticks = [0.0];

        for ($i = 1; ($i - 1) * $step < $max; $i++) {
            $ticks[] = $i * $step;
        }

        return $ticks;
    }

    /**
     * Todas las marcas de un eje usan la misma unidad, que depende de la mayor.
     */
    public static function label(float $value, float $max): string
    {
        [$divisor, $suffix] = match (true) {
            $max >= 1_000_000 => [1_000_000, ' M'],
            $max >= 10_000 => [1_000, ' mil'],
            default => [1, ''],
        };
        $value /= $divisor;

        return $value == 0 ? '0' : number_format($value, floor($value) === $value ? 0 : ($max < 1 ? 2 : 1), ',', '.').$suffix;
    }
}
