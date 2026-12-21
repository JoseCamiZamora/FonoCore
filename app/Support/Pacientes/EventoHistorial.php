<?php

namespace App\Support\Pacientes;

use Carbon\CarbonImmutable;

/**
 * Un renglón del historial del paciente (decisión del 21 dic 2026). Solo lleva texto ya decidido para quien mira:
 * lo clínico lo pone o lo quita HistorialPaciente según sus permisos.
 */
final readonly class EventoHistorial
{
    /**
     * @param  list<array{texto: string, url: string, nueva_pestana: bool}>  $enlaces
     */
    public function __construct(
        public CarbonImmutable $fecha,
        public string $titulo,
        public ?string $detalle = null,
        public array $enlaces = [],
    ) {}
}
