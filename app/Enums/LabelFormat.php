<?php

namespace App\Enums;

use App\Support\Barcode;

/**
 * Papel de etiquetas. Todas las medidas están en milímetros.
 */
enum LabelFormat: string
{
    case Letter = 'carta';
    case A4 = 'a4';
    case Roll = 'rollo';

    /** Parte del alto que ocupan las barras. */
    public const BARS = 0.4;

    private const PADDING = 2.0;

    public function label(): string
    {
        return match ($this) {
            self::Letter => 'Hoja carta: 30 etiquetas de 67 × 25 mm',
            self::A4 => 'Hoja A4: 24 etiquetas de 70 × 37 mm',
            self::Roll => 'Rollo: etiquetas de 50 × 25 mm',
        };
    }

    /**
     * @return array{paper: array{float, float}, columns: int, rows: int, width: float, height: float, left: float, top: float, gap: float}
     */
    public function layout(): array
    {
        return match ($this) {
            // Equivale a Avery 5160.
            self::Letter => ['paper' => [215.9, 279.4], 'columns' => 3, 'rows' => 10, 'width' => 66.7, 'height' => 25.4, 'left' => 4.8, 'top' => 12.7, 'gap' => 3.1],
            // Equivale a Avery 3474.
            self::A4 => ['paper' => [210.0, 297.0], 'columns' => 3, 'rows' => 8, 'width' => 70.0, 'height' => 37.0, 'left' => 0.0, 'top' => 0.5, 'gap' => 0.0],
            self::Roll => ['paper' => [50.0, 25.0], 'columns' => 1, 'rows' => 1, 'width' => 50.0, 'height' => 25.0, 'left' => 0.0, 'top' => 0.0, 'gap' => 0.0],
        };
    }

    /**
     * @return array{image: string, width: float}|null
     */
    public function barcode(string $code): ?array
    {
        return Barcode::fit($code, $this->layout()['width'] - 2 * self::PADDING);
    }
}
