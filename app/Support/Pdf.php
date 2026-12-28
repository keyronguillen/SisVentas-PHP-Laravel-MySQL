<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

class Pdf
{
    /**
     * Convierte una vista en PDF. Sin acceso a la red ni a archivos del proyecto.
     *
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     * @param  string|array{float, float}  $paper  Nombre del papel, o ancho y alto en milímetros.
     */
    public static function render(string $view, array $data, string|array $paper): string
    {
        $options = new Options([
            // DejaVu incluye símbolos de moneda como ₡, ₲ o €.
            'defaultFont' => 'DejaVu Sans',
            'isFontSubsettingEnabled' => true,
            'isRemoteEnabled' => false,
            'fontCache' => sys_get_temp_dir(),
            'tempDir' => sys_get_temp_dir(),
        ]);

        $pdf = new Dompdf($options);
        $pdf->setPaper(is_string($paper) ? $paper : [0, 0, self::points($paper[0]), self::points($paper[1])]);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
    }

    private static function points(float $millimetres): float
    {
        return $millimetres * 72 / 25.4;
    }
}
