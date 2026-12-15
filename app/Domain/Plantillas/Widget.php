<?php

namespace App\Domain\Plantillas;

/**
 * Componentes propios que una plantilla pone en un bloque (plan §3.4), además de sus campos. Sus datos no van en
 * examenes.respuestas: el audiómetro en examenes.equipo_id y los umbrales en audiometria_umbrales (HC-F3-03), los
 * diagnósticos en diagnosticos y las recomendaciones en examen_recomendaciones (HC-F3-04).
 * El VHI-10 va en vhi10_respuestas y las remisiones en examen_remisiones (HC-F4-01).
 * Cada uno va una sola vez por plantilla.
 */
enum Widget: string
{
    case Equipo = 'equipo';
    case Umbrales = 'umbrales';
    case ResultadosAudiometria = 'resultados_audiometria';
    case ComparacionBase = 'comparacion_base';
    case Diagnostico = 'diagnostico';
    case Recomendaciones = 'recomendaciones';
    case Vhi10 = 'vhi10';
    case ResultadoVhi10 = 'resultado_vhi10';
    case Remisiones = 'remisiones';

    /** El componente que debe ir en la misma plantilla, porque este muestra sus resultados. */
    public function necesita(): ?self
    {
        return match ($this) {
            self::ResultadosAudiometria, self::ComparacionBase => self::Umbrales,
            self::ResultadoVhi10 => self::Vhi10,
            default => null,
        };
    }
}
