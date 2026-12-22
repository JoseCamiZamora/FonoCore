<?php

use App\Support\Agenda\FestivosColombia;
use Carbon\CarbonImmutable;

it('calcula los 19 festivos de 2027', function () {
    expect(FestivosColombia::delAnio(2027))->toBe([
        '2027-01-01' => 'Año Nuevo',
        '2027-01-11' => 'Reyes Magos',
        '2027-03-22' => 'San José',
        '2027-03-25' => 'Jueves Santo',
        '2027-03-26' => 'Viernes Santo',
        '2027-05-01' => 'Día del Trabajo',
        '2027-05-10' => 'Ascensión del Señor',
        '2027-05-31' => 'Corpus Christi',
        '2027-06-07' => 'Sagrado Corazón',
        '2027-07-05' => 'San Pedro y San Pablo',
        '2027-07-12' => 'Virgen de Chiquinquirá',
        '2027-07-20' => 'Día de la Independencia',
        '2027-08-07' => 'Batalla de Boyacá',
        '2027-08-16' => 'Asunción de la Virgen',
        '2027-10-18' => 'Día de la Diversidad Étnica y Cultural',
        '2027-11-01' => 'Todos los Santos',
        '2027-11-15' => 'Independencia de Cartagena',
        '2027-12-08' => 'Inmaculada Concepción',
        '2027-12-25' => 'Navidad',
    ]);
});

it('dice el nombre del festivo de una fecha', function (string $fecha, ?string $nombre) {
    expect(FestivosColombia::nombre(CarbonImmutable::parse($fecha)))->toBe($nombre);
})->with([
    'Chiquinquirá pasa al lunes en 2026' => ['2026-07-13', 'Virgen de Chiquinquirá'],
    'su fecha original no es festivo' => ['2026-07-09', null],
    'antes de la Ley 2578 no existía' => ['2025-07-14', null],
    'ya cae en lunes: no se mueve' => ['2026-06-29', 'San Pedro y San Pablo'],
    'Pascua en marzo' => ['2024-03-29', 'Viernes Santo'],
    'Pascua en abril' => ['2025-04-18', 'Viernes Santo'],
    'día corriente' => ['2026-12-24', null],
]);
