<?php

namespace App\Support;

use Picqer\Barcode\Exceptions\BarcodeException;
use Picqer\Barcode\Renderers\PngRenderer;
use Picqer\Barcode\Types\TypeCode128;

/**
 * Código de barras Code 128, que admite letras, números y símbolos sin acentos.
 */
class Barcode
{
    /** Barra más fina, en milímetros, que un lector corriente distingue bien. */
    private const MIN_BAR = 0.19;

    private const MAX_BAR = 0.33;

    private const PIXELS_PER_BAR = 8;

    /** Margen blanco obligatorio a cada lado, en barras finas. */
    private const QUIET_ZONE = 10;

    /**
     * @return array{image: string, width: float}|null Null si no cabe con un tamaño legible.
     */
    public static function fit(string $code, float $maxWidth): ?array
    {
        // La librería no rechaza los acentos: dibujaría un código que se lee mal.
        if (preg_match('/^[ -~]+$/D', $code) !== 1) {
            return null;
        }

        try {
            $barcode = (new TypeCode128)->getBarcode($code);
        } catch (BarcodeException) {
            return null;
        }

        $bar = min(self::MAX_BAR, $maxWidth / ($barcode->getWidth() + 2 * self::QUIET_ZONE));

        if ($bar < self::MIN_BAR) {
            return null;
        }

        // Un número entero de píxeles por barra conserva sus anchos exactos. El PDF guarda la
        // imagen una sola vez aunque la use en cientos de etiquetas.
        $png = (new PngRenderer)->useGd()->setBackgroundColor([255, 255, 255])->render($barcode, $barcode->getWidth() * self::PIXELS_PER_BAR, 8);

        return ['image' => 'data:image/png;base64,'.base64_encode($png), 'width' => $barcode->getWidth() * $bar];
    }
}
