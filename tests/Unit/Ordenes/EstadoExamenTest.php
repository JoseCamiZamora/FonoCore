<?php

use App\Enums\EstadoExamen;

/*
| Transiciones del examen (plan §3.6, CLAUDE.md §5): se prueba la matriz completa, también lo que NO se permite.
*/

it('permite exactamente las transiciones del plan', function (EstadoExamen $desde, array $permitidos) {
    foreach (EstadoExamen::cases() as $hacia) {
        expect($desde->puedeTransicionarA($hacia))
            ->toBe(in_array($hacia, $permitidos, true), "{$desde->value} → {$hacia->value}");
    }
})->with([
    'asignado' => [EstadoExamen::Asignado, [EstadoExamen::EnProceso, EstadoExamen::NoSePresento, EstadoExamen::Cancelado, EstadoExamen::Aplazado]],
    'en proceso' => [EstadoExamen::EnProceso, [EstadoExamen::Cerrado, EstadoExamen::Cancelado]],
    'aplazado vuelve a asignado' => [EstadoExamen::Aplazado, [EstadoExamen::Asignado]],
    'cerrado es final' => [EstadoExamen::Cerrado, []],
    'no se presentó es final' => [EstadoExamen::NoSePresento, []],
    'cancelado es final' => [EstadoExamen::Cancelado, []],
]);

it('marca como finales solo Cerrado, No se presentó y Cancelado', function () {
    $finales = array_values(array_filter(EstadoExamen::cases(), fn (EstadoExamen $e) => $e->esFinal()));

    expect($finales)->toBe([EstadoExamen::Cerrado, EstadoExamen::NoSePresento, EstadoExamen::Cancelado]);
});

it('tiene una etiqueta en español para cada estado', function () {
    expect(array_map(fn (EstadoExamen $e) => $e->etiqueta(), EstadoExamen::cases()))
        ->toBe(['Asignado', 'En proceso', 'Cerrado', 'No se presentó', 'Cancelado', 'Aplazado']);
});
