<?php

namespace App\Support\Documentos;

use App\Models\Examen;
use App\Models\Profesional;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Quién firmó la historia (HC-F5-01). CerrarExamen guarda sus datos en examenes.firma como estaban ese día: si la
 * profesional cambia su firma o su registro, las historias cerradas conservan los de entonces.
 *
 * @phpstan-type Firma array{nombre: string, especialidad: string, registro: string, ruta: string, sha256: string}
 */
final class FirmaHistoria
{
    /** @return Firma */
    public static function de(Profesional $profesional): array
    {
        return [
            'nombre' => $profesional->usuario->name,
            'especialidad' => $profesional->especialidad,
            'registro' => $profesional->registro_profesional,
            'ruta' => (string) $profesional->firma_ruta,
            'sha256' => (string) $profesional->firma_sha256,
        ];
    }

    /**
     * Lista para el PDF, con la imagen comprobada contra su SHA-256.
     *
     * @return array{nombre: string, especialidad: string, registro: string, imagen: string, cuando: string}
     */
    public static function paraPdf(Examen $examen): array
    {
        // Las cerradas antes de HC-F5-01 no guardaron la firma: se usa la de su profesional.
        $firma = $examen->firma ?? self::de($examen->profesional ?? throw new RuntimeException("El examen {$examen->id} no tiene profesional."));
        $bytes = Storage::disk((string) config('profesionales.disco_firmas'))->get($firma['ruta']);

        if ($bytes === null || ! hash_equals($firma['sha256'], hash('sha256', $bytes))) {
            throw new RuntimeException("La imagen de la firma del examen {$examen->id} no está o no es la registrada.");
        }

        return [
            'nombre' => $firma['nombre'],
            'especialidad' => $firma['especialidad'],
            'registro' => $firma['registro'],
            'imagen' => ImagenPdf::incrustar($bytes),
            'cuando' => (string) $examen->cerrado_en?->timezone(config('app.timezone'))->format('d/m/Y \a \l\a\s H:i'),
        ];
    }
}
