<?php

use App\Domain\Audiometria\Audiometria;
use App\Domain\Audiometria\Calculadora;
use App\Domain\Audiometria\Clasificacion;
use App\Domain\Audiometria\ClasificadorGatisst;
use App\Domain\Audiometria\Comparacion;
use App\Domain\Audiometria\ComparadorBase;
use App\Domain\Audiometria\Escalas;
use App\Domain\Audiometria\Interpretacion;
use App\Domain\Audiometria\Oido;
use App\Domain\Audiometria\Parametros;
use App\Domain\Audiometria\ParametrosInvalidos;
use App\Domain\Audiometria\UmbralesInvalidos;

/** Parámetros de prueba, propios de este archivo: cambiar config/clinico.php no los afecta. */
function parametrosDePrueba(array $cambios = []): array
{
    return array_replace([
        'simulados' => true,
        'frecuencias' => [500, 1000, 2000, 4000],
        'db_minimo' => -10, 'db_maximo' => 120, 'paso_db' => 5, 'db_no_respuesta' => 125,
        'frecuencias_pta' => [500, 1000, 2000],
        'frecuencias_sal' => [500, 1000, 2000],
        'grados_sal' => [['grado' => 'A', 'hasta' => 20, 'descripcion' => 'Bien'], ['grado' => 'B', 'hasta' => null, 'descripcion' => 'Mal']],
        'frecuencia_eli' => 4000,
        'grados_eli' => [['grado' => 'A', 'hasta' => 10, 'descripcion' => 'Bien'], ['grado' => 'B', 'hasta' => null, 'descripcion' => 'Mal']],
        'correccion_presbiacusia' => ['H' => [['desde' => 0, 'correccion' => 0], ['desde' => 40, 'correccion' => 10]]],
        'limite_normal_db' => 25,
        'larsen_frecuencia_central' => 4000,
        'larsen_frecuencias_vecinas' => [2000],
        'larsen_frecuencias_conversacionales' => [500, 1000],
        'zona_lenguaje' => [500, 1000, 2000],
        'limite_funcional_pta_db' => 40,
        'cambio_significativo_db' => 15,
        'frecuencias_comparacion' => [1000, 2000, 4000],
    ], $cambios);
}

function audiometria(array $derecho, array $izquierdo, ?Parametros $p = null): Audiometria
{
    $f = [500, 1000, 2000, 4000];

    return Audiometria::desde(['derecho' => array_combine($f, $derecho), 'izquierdo' => array_combine($f, $izquierdo)], $p ?? Parametros::desde(parametrosDePrueba()));
}

beforeEach(fn () => $this->p = Parametros::desde(parametrosDePrueba()));

it('rechaza umbrales fuera de rango, fuera de paso o de frecuencias que no se miden', function (array $derecho) {
    expect(fn () => Audiometria::desde(['derecho' => $derecho], $this->p))->toThrow(UmbralesInvalidos::class);
})->with([
    'muy bajo' => [[500 => -15]],
    'muy alto' => [[500 => 125]],
    'no va de 5 en 5' => [[500 => 12]],
    'texto' => [[500 => 'diez']],
    'frecuencia que no se mide' => [[750 => 10]],
]);

it('calcula PTA y SAL, y nada si falta un umbral', function () {
    $a = audiometria([10, 15, 25, 40], [10, 15, null, 40]);

    expect(Escalas::pta($a, Oido::Derecho, $this->p))->toBe(16.7)
        ->and(Escalas::sal($a, Oido::Derecho, $this->p)?->grado)->toBe('A')
        ->and(Escalas::pta($a, Oido::Izquierdo, $this->p))->toBeNull()
        ->and(Escalas::sal($a, Oido::Izquierdo, $this->p))->toBeNull();
});

it('una "no respuesta" cuenta con el valor configurado', function () {
    $a = Audiometria::desde(['derecho' => [500 => 'NR', 1000 => 10, 2000 => 10, 4000 => 10]], $this->p);

    expect($a->sinRespuesta(Oido::Derecho, 500))->toBeTrue()
        ->and(Escalas::pta($a, Oido::Derecho, $this->p))->toBe(48.3);
});

it('corrige el ELI por edad y solo con un sexo de la tabla', function () {
    $a = audiometria([10, 10, 10, 20], [10, 10, 10, 20]);

    expect(Escalas::eli($a, Oido::Derecho, $this->p, 30, 'H')?->grado)->toBe('B')
        ->and(Escalas::eli($a, Oido::Derecho, $this->p, 45, 'H')?->valor)->toBe(10.0)
        ->and(Escalas::eli($a, Oido::Derecho, $this->p, 45, 'H')?->grado)->toBe('A')
        ->and(Escalas::eli($a, Oido::Derecho, $this->p, 45, 'I'))->toBeNull()
        ->and(Escalas::eli($a, Oido::Derecho, $this->p, null, 'H'))->toBeNull();
});

it('gradúa Larsen', function (array $umbrales, string $grado) {
    expect(Escalas::larsen(audiometria($umbrales, $umbrales), Oido::Derecho, $this->p)['grado'] ?? null)->toBe($grado);
})->with([
    'normal' => [[10, 10, 20, 25], 'Normal'],
    'solo la central' => [[10, 10, 20, 30], 'Grado I'],
    'central y vecina' => [[10, 10, 30, 40], 'Grado II'],
    'conversacional' => [[30, 10, 20, 20], 'Grado III'],
]);

it('sugiere la clasificación de cada oído y la interpretación', function (array $umbrales, Clasificacion $esperada) {
    expect(ClasificadorGatisst::oido(audiometria($umbrales, $umbrales), Oido::Derecho, $this->p)['clasificacion'] ?? null)->toBe($esperada);
})->with([
    'normal, en el límite' => [[25, 25, 25, 25], Clasificacion::Normal],
    'zona de lenguaje normal' => [[10, 10, 20, 50], Clasificacion::NormalZonaLenguajeConDescensos],
    'funcional' => [[20, 30, 45, 50], Clasificacion::FuncionalZonaLenguajeConDescensos],
    'hipoacusia' => [[40, 45, 50, 60], Clasificacion::Hipoacusia],
]);

it('interpreta los dos oídos', function () {
    expect(ClasificadorGatisst::interpretacion(Clasificacion::Normal, Clasificacion::Normal))->toBe(Interpretacion::NormalBilateral)
        ->and(ClasificadorGatisst::interpretacion(Clasificacion::Hipoacusia, Clasificacion::Normal))->toBe(Interpretacion::DescensoUnilateral)
        ->and(ClasificadorGatisst::interpretacion(Clasificacion::Hipoacusia, Clasificacion::NormalZonaLenguajeConDescensos))->toBe(Interpretacion::DescensoBilateral)
        ->and(ClasificadorGatisst::interpretacion(null, Clasificacion::Normal))->toBeNull();
});

it('compara con la base: CUAT la primera vez, CUAP si la confirmación lo mantiene', function () {
    $base = audiometria([10, 10, 10, 20], [10, 10, 10, 20]);
    $peor = audiometria([10, 10, 10, 35], [10, 10, 10, 30]);

    expect(ComparadorBase::comparar($peor, null, $this->p, false)['comparacion'])->toBe(Comparacion::NoSeCompara)
        ->and(ComparadorBase::comparar($base, $base, $this->p, false)['comparacion'])->toBe(Comparacion::SinCambios)
        ->and(ComparadorBase::comparar($peor, $base, $this->p, false))->toMatchArray(['comparacion' => Comparacion::Cuat, 'proponerComoBase' => false])
        ->and(ComparadorBase::comparar($peor, $base, $this->p, false)['cambios'])->toHaveCount(1)
        ->and(ComparadorBase::comparar($peor, $base, $this->p, true))->toMatchArray(['comparacion' => Comparacion::Cuap, 'proponerComoBase' => true])
        ->and(ComparadorBase::comparar($base, $peor, $this->p, true)['comparacion'])->toBe(Comparacion::SinCambios);
});

it('usa los cortes de la configuración, no unos fijos', function () {
    $a = audiometria([10, 10, 30, 30], [10, 10, 10, 10]);
    $estricto = Parametros::desde(parametrosDePrueba(['limite_normal_db' => 35]));

    expect(Calculadora::calcular($a, null, $this->p, 30, 'H')['interpretacion'])->toBe(Interpretacion::DescensoUnilateral)
        ->and(Calculadora::calcular($a, null, $estricto, 30, 'H')['interpretacion'])->toBe(Interpretacion::NormalBilateral)
        ->and(Calculadora::calcular($a, null, $estricto, 30, 'H')['simulados'])->toBeTrue();
});

it('rechaza parámetros mal escritos', function (array $cambios, string $mensaje) {
    expect(fn () => Parametros::desde(parametrosDePrueba($cambios)))->toThrow(ParametrosInvalidos::class, $mensaje);
})->with([
    'frecuencias desordenadas' => [['frecuencias' => [1000, 500]], 'de menor a mayor'],
    'PTA con una frecuencia que no se mide' => [['frecuencias_pta' => [750]], 'no se miden'],
    'grados que no crecen' => [['grados_sal' => [['grado' => 'A', 'hasta' => 20, 'descripcion' => 'x'], ['grado' => 'B', 'hasta' => 10, 'descripcion' => 'y'], ['grado' => 'C', 'hasta' => null, 'descripcion' => 'z']]], 'creciente'],
    'último grado con tope' => [['grados_eli' => [['grado' => 'A', 'hasta' => 10, 'descripcion' => 'x']]], 'creciente'],
    'límite que no es número' => [['limite_normal_db' => '25'], 'limite_normal_db'],
    'rango de dB al revés' => [['db_minimo' => 130], 'db_minimo'],
    'presbiacusia sin tramos crecientes' => [['correccion_presbiacusia' => ['H' => [['desde' => 40, 'correccion' => 1], ['desde' => 30, 'correccion' => 2]]]], 'creciente'],
]);

it('al comparar con la base dice "sin respuesta" en vez de una diferencia en dB', function () {
    $base = audiometria([10, 10, 10, 20], [10, 10, 10, 10]);
    $actual = audiometria([10, 10, 10, Audiometria::NO_RESPUESTA], [10, 10, 10, 10]);

    expect(ComparadorBase::comparar($actual, $base, $this->p, false)['detalle'])->toContain('Oído derecho 4000 Hz sin respuesta (base 20 dB)');
});
