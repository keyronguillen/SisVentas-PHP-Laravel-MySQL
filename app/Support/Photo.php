<?php

namespace App\Support;

/**
 * Fotos de los artículos.
 */
class Photo
{
    /** Lado mayor, en píxeles. El navegador ya las envía con este tamaño (resources/js/app.js). */
    public const SIDE = 600;

    /**
     * Vuelve a crear la imagen en WebP: reduce su tamaño y descarta todo lo que no sea imagen,
     * como la ubicación que guardan los móviles. Devuelve null si no se puede leer.
     */
    public static function toWebp(string $contents): ?string
    {
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);
        $longest = max(imagesx($image), imagesy($image));

        if ($longest > self::SIDE) {
            $scale = self::SIDE / $longest;
            $image = imagescale($image, max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)));

            if ($image === false) {
                return null;
            }
        }

        imagesavealpha($image, true);
        ob_start();
        imagewebp($image, null, 80);

        return ob_get_clean() ?: null;
    }
}
