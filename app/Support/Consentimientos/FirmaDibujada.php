<?php

namespace App\Support\Consentimientos;

/**
 * Firma dibujada en pantalla (signature_pad), recibida como data-URI PNG (HC-F1-06).
 *
 * No se confía en el navegador: se exige un PNG real, de tamaño razonable y con trazo (un recuadro en blanco
 * no es una firma). Usa GD, igual que la compresión de la foto del paciente.
 */
final class FirmaDibujada
{
    /** Píxeles con tinta, como mínimo, para considerar que hay un trazo. */
    private const PIXELES_MINIMOS = 30;

    /**
     * Bytes del PNG, o null si el valor no es una firma válida (no es PNG, es demasiado grande o está en blanco).
     */
    public static function bytes(mixed $dataUri): ?string
    {
        if (! is_string($dataUri) || preg_match('#\Adata:image/png;base64,([A-Za-z0-9+/]+={0,2})\z#', $dataUri, $partes) !== 1) {
            return null;
        }

        $bytes = base64_decode($partes[1], true);

        if ($bytes === false || strlen($bytes) > (int) config('consentimientos.firma_max_kb') * 1024) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] < 50 || $info[1] < 30) {
            return null;
        }

        return self::tieneTrazo($bytes) ? $bytes : null;
    }

    private static function tieneTrazo(string $bytes): bool
    {
        $imagen = @imagecreatefromstring($bytes);

        if ($imagen === false) {
            return false;
        }

        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $conTinta = 0;

        for ($y = 0; $y < $alto; $y += 2) {
            for ($x = 0; $x < $ancho; $x += 2) {
                $color = imagecolorsforindex($imagen, (int) imagecolorat($imagen, $x, $y));
                $opaco = $color['alpha'] < 64;
                $oscuro = ($color['red'] + $color['green'] + $color['blue']) < 600;

                if ($opaco && $oscuro && ++$conTinta >= self::PIXELES_MINIMOS) {
                    imagedestroy($imagen);

                    return true;
                }
            }
        }

        imagedestroy($imagen);

        return false;
    }
}
