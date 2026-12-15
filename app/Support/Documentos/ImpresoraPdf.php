<?php

namespace App\Support\Documentos;

use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Illuminate\Support\Facades\File;

/**
 * Convierte una vista en PDF tamaño carta con dompdf (plan §3.8). El pie con el número de página se dibuja después de
 * maquetar, porque dompdf solo conoce el total de páginas al final (y enable_php sigue apagado).
 *
 * Usa DejaVu Sans, que viene con dompdf: las fuentes propias del PDF no tienen signos como ≥ o →, y en una historia
 * clínica no se puede perder un carácter.
 */
final class ImpresoraPdf
{
    private const FUENTE = 'DejaVu Sans';

    private const MARGEN = 45.0;

    private const GRIS = [0.29, 0.33, 0.38];

    private const LINEA = [0.79, 0.82, 0.85];

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $pie  Renglones del pie, a la izquierda
     * @param  string  $continuacion  De quién es el documento, arriba desde la segunda página
     */
    public static function imprimir(string $vista, array $datos, array $pie, string $continuacion): string
    {
        File::ensureDirectoryExists((string) config('dompdf.options.font_cache'));

        $pdf = Pdf::loadView($vista, $datos)->setPaper('letter')->setOption(['isFontSubsettingEnabled' => true, 'defaultFont' => self::FUENTE]);
        $pdf->render();

        $pdf->getDomPDF()->getCanvas()->page_script(function (int $pagina, int $total, Canvas $lienzo, FontMetrics $fuentes) use ($pie, $continuacion) {
            $fuente = $fuentes->getFont(self::FUENTE);
            $derecha = $lienzo->get_width() - self::MARGEN;
            $y = $lienzo->get_height() - 46;

            $lienzo->set_opacity(1); // La marca de agua deja puesta la suya.
            $lienzo->line(self::MARGEN, $y - 5, $derecha, $y - 5, self::LINEA, 0.75);

            foreach ($pie as $i => $renglon) {
                $lienzo->text(self::MARGEN, $y + $i * 10, $renglon, $fuente, 7, self::GRIS);
            }

            $numero = "Página {$pagina} de {$total}";
            $lienzo->text($derecha - $fuentes->getTextWidth($numero, $fuente, 7), $y, $numero, $fuente, 7, self::GRIS);

            if ($pagina > 1) {
                $lienzo->text(self::MARGEN, 22, $continuacion, $fuente, 7, self::GRIS);
            }
        });

        return $pdf->output();
    }
}
