<?php

use App\Support\Agenda\Bloque;
use Carbon\CarbonImmutable;

it('divide el espacio en bloques seguidos y descarta el rato que sobra', function (string $desde, string $hasta, int $minutos, array $horas) {
    $bloques = Bloque::dividir(CarbonImmutable::parse("2026-12-15 {$desde}"), CarbonImmutable::parse("2026-12-15 {$hasta}"), $minutos);

    expect(array_map(fn (Bloque $b) => $b->inicio->format('H:i'), $bloques))->toBe($horas);
})->with([
    'exacto' => ['08:00', '12:00', 40, ['08:00', '08:40', '09:20', '10:00', '10:40', '11:20']],
    'sobra un rato' => ['14:00', '15:30', 40, ['14:00', '14:40']],
    'no cabe ninguno' => ['08:00', '08:30', 40, []],
    'duración inválida' => ['08:00', '12:00', 0, []],
]);

it('no cuenta como cruce tocarse en el borde', function () {
    $hora = fn (string $h) => CarbonImmutable::parse("2026-12-15 {$h}");
    $bloque = new Bloque($hora('08:00'), $hora('08:40'));

    expect($bloque->seCruzaCon($hora('08:40'), $hora('09:20')))->toBeFalse()
        ->and($bloque->seCruzaCon($hora('08:30'), $hora('09:10')))->toBeTrue();
});
