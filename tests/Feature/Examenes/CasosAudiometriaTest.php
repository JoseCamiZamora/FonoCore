<?php

use App\Domain\Audiometria\Audiometria;
use App\Domain\Audiometria\Calculadora;
use App\Domain\Audiometria\Oido;
use App\Support\Examenes\ParametrosClinicos;

/*
| Criterio de salida de F3 (plan §6): los casos de la profesional pasan como pruebas con los mismos resultados que
| ella obtuvo. Mientras llegan, se usan casos simulados (decisión del 15 de diciembre de 2026), cuyos resultados
| calcula aparte tests/Fixtures/audiometria/generar-casos-simulados.py. Cuando exista casos-reales.json, se prueba
| ese también.
*/

dataset('casos de audiometría', function () {
    foreach (glob(dirname(__DIR__, 2).'/Fixtures/audiometria/casos-*.json') ?: [] as $archivo) {
        foreach (json_decode((string) file_get_contents($archivo), true, flags: JSON_THROW_ON_ERROR)['casos'] as $caso) {
            yield basename($archivo, '.json').' · '.$caso['caso'] => [$caso];
        }
    }
});

it('calcula lo mismo que el caso', function (array $caso) {
    $p = ParametrosClinicos::audiometria();
    $base = $caso['base'] === null ? null : Audiometria::desde($caso['base'], $p);
    $r = Calculadora::calcular(Audiometria::desde($caso['actual'], $p), $base, $p, $caso['edad'], $caso['sexo'], $caso['es_confirmacion']);

    foreach (Oido::cases() as $oido) {
        $esperado = $caso['esperado'][$oido->value];
        $calculado = $r['oidos'][$oido->value];

        expect([
            'pta' => $calculado['pta'],
            'sal' => $calculado['sal']?->grado,
            'eli' => $calculado['eli']?->grado,
            'larsen' => $calculado['larsen']['grado'] ?? null,
            'clasificacion' => $calculado['clasificacion']['clasificacion']->value ?? null,
        ])->toEqual($esperado, $oido->etiqueta());
    }

    expect($r['interpretacion']?->value)->toBe($caso['esperado']['interpretacion'])
        ->and($r['comparacion']['comparacion']->value)->toBe($caso['esperado']['comparacion'])
        ->and($r['comparacion']['proponerComoBase'])->toBe($caso['esperado']['proponer_como_base']);
})->with('casos de audiometría');

it('los parámetros de config/clinico.php están bien escritos y siguen marcados como simulados', function () {
    // Cuando lleguen las reglas de la profesional, se pone 'simulados' => false y esta prueba se actualiza.
    expect(ParametrosClinicos::audiometria()->simulados)->toBeTrue();
});
