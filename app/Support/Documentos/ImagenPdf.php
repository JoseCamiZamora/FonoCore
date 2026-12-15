<?php

namespace App\Support\Documentos;

use finfo;
use InvalidArgumentException;

/** Imágenes para dompdf: van dentro del HTML como data-URI, porque no lee archivos de fuera de public/. */
final class ImagenPdf
{
    private const FORMATOS = ['image/png', 'image/jpeg'];

    public static function incrustar(string $bytes): string
    {
        $tipo = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        if (! in_array($tipo, self::FORMATOS, true)) {
            throw new InvalidArgumentException('La imagen del documento debe ser PNG o JPG.');
        }

        return "data:{$tipo};base64,".base64_encode($bytes);
    }

    public static function svg(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
