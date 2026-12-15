<?php

use App\Domain\Plantillas\Plantilla;
use App\Domain\Voz\CalculadoraVhi10;
use App\Domain\Voz\DominioVhi10;
use App\Domain\Voz\InterpretacionVhi10;
use App\Domain\Voz\ParametrosVhi10;
use App\Support\Examenes\ParametrosClinicos;
use App\Support\Examenes\Vhi10Historia;

/*
| Criterio de salida de F4 (plan §6): el VHI-10 da lo mismo que los 5 casos de la profesional. Mientras llegan, se
| usan casos simulados; cuando exista casos-reales.json, se prueba ese también (tests/Fixtures/voz/LEEME.md).
*/

dataset('casos de voz', function () {
    foreach (glob(dirname(__DIR__, 2).'/Fixtures/voz/casos-*.json') ?: [] as $archivo) {
        foreach (json_decode((string) file_get_contents($archivo), true, flags: JSON_THROW_ON_ERROR)['casos'] as $caso) {
            yield basename($archivo, '.json').' · '.$caso['caso'] => [$caso];
        }
    }
});

/** @return array<int, DominioVhi10> */
function dominiosVoz(): array
{
    return Vhi10Historia::dominios(Plantilla::desde(json_decode((string) file_get_contents(base_path('plantillas/voz/v1.json')), true)));
}

it('calcula lo mismo que el caso', function (array $caso) {
    $r = CalculadoraVhi10::calcular(array_combine(range(1, 10), $caso['respuestas']), dominiosVoz(), ParametrosClinicos::vhi10());

    expect(['total' => $r['total'], ...array_map(fn ($d) => $d['puntaje'], $r['dominios']), 'interpretacion' => $r['interpretacion']?->value])
        ->toEqual($caso['esperado']);
})->with('casos de voz');

it('con respuestas pendientes da el parcial, pero no interpreta', function () {
    $r = CalculadoraVhi10::calcular([1 => 4, 2 => 4, 3 => 4, 4 => 4], dominiosVoz(), ParametrosClinicos::vhi10());

    expect($r['total'])->toBe(16)
        ->and($r['interpretacion'])->toBeNull()
        ->and($r['detalle'])->toBe('Faltan 6 respuestas para sugerir.')
        ->and(array_column($r['dominios'], 'maximo'))->toBe([20, 12, 8]);
});

it('el corte sale de la configuración y se valida', function () {
    $doce = array_combine(range(1, 10), [2, 2, 1, 0, 0, 2, 2, 1, 0, 2]);
    $con = fn (mixed $corte) => CalculadoraVhi10::calcular($doce, dominiosVoz(), ParametrosVhi10::desde(['corte' => $corte]))['interpretacion'];

    expect($con(11))->toBe(InterpretacionVhi10::PorEncimaDelCorte)
        ->and($con(12))->toBe(InterpretacionVhi10::DentroDeLoEsperado)
        ->and(fn () => $con('11'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $con(40))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CalculadoraVhi10::calcular([1 => 5], dominiosVoz(), ParametrosClinicos::vhi10()))->toThrow(InvalidArgumentException::class);
});

it('el corte de config/clinico.php sigue marcado como simulado', function () {
    // Cuando la profesional entregue el suyo, se pone 'simulados' => false y esta prueba se actualiza.
    expect(ParametrosClinicos::vhi10()->simulados)->toBeTrue();
});
