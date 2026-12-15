<?php

namespace App\Domain\Plantillas;

/**
 * Reglas de validación de Laravel generadas desde la plantilla (plan §3.4), en dos niveles:
 * - borrador: solo tipos, opciones y rangos; nada es obligatorio.
 * - cierre: además, los obligatorios que aplican.
 */
final class ReglasValidacion
{
    public const MAX_TEXTO = 255;

    public const MAX_TEXTO_LARGO = 2000;

    public const MAX_FILAS = 20;

    /**
     * @param  array<string, mixed>  $respuestas  Para saber qué campos condicionales aplican
     * @return array<string, list<string>>
     */
    public static function para(Plantilla $plantilla, array $respuestas, bool $cierre): array
    {
        $reglas = [];

        foreach ($plantilla->campos as $campo) {
            if (! $campo->aplica($respuestas)) {
                continue;
            }

            $reglas[$campo->clave] = [self::presencia($campo, $cierre), ...self::tipo($campo)];

            if ($campo->tipo === TipoCampo::Casillas) {
                $reglas["{$campo->clave}.*"] = ['string', 'in:'.implode(',', array_keys($campo->opciones))];
            }

            foreach ($campo->columnas as $columna) {
                $reglas["{$campo->clave}.*.{$columna->clave}"] = [self::presencia($columna, $cierre), ...self::tipo($columna)];
            }
        }

        return $reglas;
    }

    private static function presencia(Campo $campo, bool $cierre): string
    {
        return $cierre && $campo->obligatorio ? 'required' : 'nullable';
    }

    /** @return list<string> */
    private static function tipo(Campo $campo): array
    {
        return match ($campo->tipo) {
            TipoCampo::Opcion => ['string', 'in:'.implode(',', array_keys($campo->opciones))],
            TipoCampo::Casillas => ['array'],
            TipoCampo::Texto => ['string', 'max:'.($campo->max ?? self::MAX_TEXTO)],
            TipoCampo::TextoLargo => ['string', 'max:'.($campo->max ?? self::MAX_TEXTO_LARGO)],
            TipoCampo::Fecha => ['date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:today'],
            TipoCampo::Filas => ['array', 'max:'.$campo->maximoDeFilas()],
            TipoCampo::Numero => array_values(array_filter([
                'numeric',
                $campo->min !== null ? "min:{$campo->min}" : null,
                $campo->max !== null ? "max:{$campo->max}" : null,
                $campo->paso !== null ? "multiple_of:{$campo->paso}" : null,
            ])),
        };
    }
}
