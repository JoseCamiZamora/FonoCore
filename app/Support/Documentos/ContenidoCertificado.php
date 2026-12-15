<?php

namespace App\Support\Documentos;

use App\Domain\Plantillas\DatoCertificado;
use App\Domain\Plantillas\ResultadoCertificado;
use App\Models\Examen;
use App\Models\NotaAclaratoria;
use App\Models\RecomendacionExamen;
use App\Models\RemisionExamen;
use App\Support\Examenes\EncabezadoHistoria;
use LogicException;

/**
 * Lo que la empresa puede ver de un examen (CLAUDE.md, regla 4). Es una lista cerrada: la vista del certificado recibe
 * solo esto, nunca el examen ni sus respuestas. Para que algo más salga hay que agregarlo aquí, a propósito.
 *
 * No salen: antecedentes, respuestas, cálculos, diagnósticos, el motivo de las remisiones, el texto libre de las
 * recomendaciones, las que el catálogo deja solo en la historia ni el texto de las notas aclaratorias.
 *
 * @phpstan-type Certificado array{
 *     examen: string, orden: string,
 *     datos: array<string, string>,
 *     resultado: string, restricciones: string|null, corregido: string|null,
 *     recomendaciones: list<string>, remisiones: list<string>,
 * }
 */
final class ContenidoCertificado
{
    /** Las plantillas anteriores a HC-F5-01 no dicen cuál es el resultado: con ellas no hay certificado. */
    public static function disponible(Examen $examen): bool
    {
        return $examen->plantilla?->plantilla()->campoDelCertificado(DatoCertificado::Resultado) !== null;
    }

    /**
     * El resultado y las restricciones que valen hoy: los de la historia, o los de la última nota que los corrigió.
     *
     * @return array{resultado: ResultadoCertificado, restricciones: string|null, correccion: NotaAclaratoria|null}
     */
    public static function vigente(Examen $examen): array
    {
        $correccion = $examen->notas()->whereNotNull('certificado_resultado')->reorder('id', 'desc')->first();

        if ($correccion?->certificado_resultado !== null) {
            return ['resultado' => $correccion->certificado_resultado, 'restricciones' => $correccion->certificado_restricciones, 'correccion' => $correccion];
        }

        $plantilla = $examen->plantilla?->plantilla();
        $respuestas = $examen->respuestas ?? [];
        $campo = $plantilla?->campoDelCertificado(DatoCertificado::Resultado);
        $restricciones = $plantilla?->campoDelCertificado(DatoCertificado::Restricciones);

        return [
            'resultado' => $campo?->resultados[$respuestas[$campo->clave] ?? '']
                ?? throw new LogicException("El examen {$examen->id} no tiene resultado para el certificado."),
            'restricciones' => $restricciones?->texto($respuestas[$restricciones->clave] ?? null),
            'correccion' => null,
        ];
    }

    /** @return Certificado */
    public static function de(Examen $examen): array
    {
        $vigente = self::vigente($examen);
        $encabezado = EncabezadoHistoria::de($examen);
        $dato = fn (string $grupo, string $etiqueta) => EncabezadoHistoria::dato($encabezado, $grupo, $etiqueta);

        return [
            'examen' => $examen->tipoExamen->nombre,
            'orden' => $examen->orden->numero,
            'datos' => array_filter([
                'Trabajador' => $dato('Trabajador', 'Nombre'),
                'Documento' => $dato('Trabajador', 'Documento'),
                'Empresa' => $dato('Orden', 'Empresa convenio'),
                'NIT' => $dato('Orden', 'NIT del convenio'),
                'Cargo' => $dato('Orden', 'Cargo'),
                'Evaluación' => $dato('Orden', 'Tipo de evaluación'),
                'Fecha del examen' => $examen->iniciado_en?->timezone(config('app.timezone'))->format('d/m/Y'),
                'Énfasis' => $dato('Orden', 'Énfasis'),
            ], fn (?string $valor) => $valor !== null && $valor !== ''),
            'resultado' => $vigente['resultado']->etiqueta(),
            'restricciones' => $vigente['restricciones'],
            'corregido' => $vigente['correccion']?->created_at->timezone(config('app.timezone'))->format('d/m/Y'),
            'recomendaciones' => array_values($examen->recomendaciones()->whereRelation('recomendacion', 'en_certificado', true)->get()
                ->map(fn (RecomendacionExamen $r) => $r->nombre)->all()),
            'remisiones' => array_values($examen->remisiones()->get()->map(fn (RemisionExamen $r) => $r->aQuien())->all()),
        ];
    }
}
