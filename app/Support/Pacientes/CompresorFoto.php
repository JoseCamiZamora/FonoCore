<?php

namespace App\Support\Pacientes;

use GdImage;
use RuntimeException;

/**
 * Comprime la foto del paciente antes de guardarla (plan §4.2 y §4.3: el espacio se controla
 * comprimiendo, no borrando). Usa la extensión GD de PHP, sin librerías adicionales.
 *
 * Endereza las fotos de celular según su orientación EXIF, reduce el lado más largo a
 * "registro.foto_lado_maximo" píxeles (nunca agranda), pone fondo blanco a las transparencias
 * y guarda en JPG con "registro.foto_calidad_jpg".
 */
final class CompresorFoto
{
    /**
     * @return string Bytes del JPG comprimido.
     */
    public static function comprimir(string $rutaOriginal): string
    {
        $contenido = @file_get_contents($rutaOriginal);
        $imagen = $contenido !== false ? @imagecreatefromstring($contenido) : false;

        if ($imagen === false) {
            throw new RuntimeException('El archivo de la foto no es una imagen válida.');
        }

        $imagen = self::enderezar($imagen, $rutaOriginal);
        $imagen = self::reducir($imagen, (int) config('registro.foto_lado_maximo'));

        ob_start();
        imagejpeg($imagen, null, (int) config('registro.foto_calidad_jpg'));

        return (string) ob_get_clean();
    }

    private static function enderezar(GdImage $imagen, string $ruta): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $imagen;
        }

        $exif = @exif_read_data($ruta);
        $orientacion = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angulo = match ($orientacion) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angulo === 0) {
            return $imagen;
        }

        $girada = imagerotate($imagen, $angulo, 0);

        return $girada !== false ? $girada : $imagen;
    }

    private static function reducir(GdImage $imagen, int $ladoMaximo): GdImage
    {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = min(1, $ladoMaximo / max($ancho, $alto));

        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);

        if ($lienzo === false) {
            throw new RuntimeException('No se pudo procesar la foto.');
        }

        imagefill($lienzo, 0, 0, (int) imagecolorallocate($lienzo, 255, 255, 255));
        imagecopyresampled($lienzo, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        return $lienzo;
    }
}
