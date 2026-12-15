<?php

namespace App\Support\Documentos;

use App\Enums\EstadoExamen;
use App\Enums\TipoDocumentoExamen;
use App\Models\DocumentoExamen;
use App\Models\Examen;

/**
 * Qué documentos debe tener un examen cerrado (HC-F5-01). La versión sale de los datos y no de un contador, así que
 * repetir la generación nunca duplica un documento.
 */
final class DocumentosDeExamen
{
    /** @return array<string, int> tipo => versión que corresponde hoy */
    public static function esperados(Examen $examen): array
    {
        if ($examen->estado !== EstadoExamen::Cerrado || $examen->plantilla === null) {
            return [];
        }

        // Cada nota aclaratoria es una versión nueva de la historia; del certificado, solo las que lo corrigen.
        $esperados = [TipoDocumentoExamen::Historia->value => 1 + $examen->notas()->count()];

        return ContenidoCertificado::disponible($examen) ? $esperados + [
            TipoDocumentoExamen::Certificado->value => 1 + $examen->notas()->whereNotNull('certificado_resultado')->count(),
        ] : $esperados;
    }

    /** @return list<TipoDocumentoExamen> Los que todavía no se han generado */
    public static function pendientes(Examen $examen): array
    {
        $hechos = $examen->documentos()->get()->map(fn (DocumentoExamen $d) => "{$d->tipo->value}-{$d->version}")->all();
        $pendientes = [];

        foreach (self::esperados($examen) as $tipo => $version) {
            if (! in_array("{$tipo}-{$version}", $hechos, true)) {
                $pendientes[] = TipoDocumentoExamen::from($tipo);
            }
        }

        return $pendientes;
    }
}
