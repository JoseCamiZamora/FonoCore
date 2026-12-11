<?php

use App\Support\Pacientes\Edad;
use Carbon\CarbonImmutable;

function edadEntre(string $nacimiento, string $hoy): int
{
    return Edad::enAnios(CarbonImmutable::parse($nacimiento), CarbonImmutable::parse($hoy));
}

it('calcula la edad cumplida en años', function (string $nacimiento, string $hoy, int $esperada) {
    expect(edadEntre($nacimiento, $hoy))->toBe($esperada);
})->with([
    'cumple años hoy' => ['1990-12-11', '2026-12-11', 36],
    'cumple años mañana' => ['1990-12-12', '2026-12-11', 35],
    'cumplió ayer' => ['1990-12-10', '2026-12-11', 36],
    'menor de edad: cumple 18 mañana' => ['2008-12-12', '2026-12-11', 17],
    'mayor de edad: cumple 18 hoy' => ['2008-12-11', '2026-12-11', 18],
    'nació hoy' => ['2026-12-11', '2026-12-11', 0],
    '29 de febrero: en año no bisiesto, el 28 aún no cumple' => ['2000-02-29', '2027-02-28', 26],
    '29 de febrero: en año no bisiesto, cumple el 1 de marzo' => ['2000-02-29', '2027-03-01', 27],
    '29 de febrero: en año bisiesto, cumple el 29' => ['2000-02-29', '2028-02-29', 28],
    '29 de febrero: en año bisiesto, el 28 aún no cumple' => ['2000-02-29', '2028-02-28', 27],
]);

it('no devuelve edades negativas si la fecha de nacimiento es futura', function () {
    expect(edadEntre('2027-01-01', '2026-12-11'))->toBe(0);
});
