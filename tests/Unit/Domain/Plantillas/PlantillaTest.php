<?php

use App\Domain\Plantillas\DatoCertificado;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\PlantillaInvalida;
use App\Domain\Plantillas\ReglasValidacion;
use App\Domain\Plantillas\Respuestas;
use App\Domain\Plantillas\Sugerencia;
use App\Domain\Plantillas\Widget;
use Database\Factories\PlantillaExamenFactory;

it('lee secciones, campos, listas compartidas y columnas', function () {
    $plantilla = Plantilla::desde(PlantillaExamenFactory::definicion());

    expect(array_keys($plantilla->secciones))->toBe(['primera', 'segunda'])
        ->and(array_keys($plantilla->campos))->toBe(['oido', 'oido_cual', 'riesgos', 'horas', 'ultima', 'trabajos'])
        ->and($plantilla->campos['oido']->opciones)->toBe(['normal' => 'Normal', 'anormal' => 'Anormal'])
        ->and($plantilla->campos['trabajos']->columnas)->toHaveCount(2)
        ->and(array_map(fn ($c) => $c->clave, $plantilla->camposDe('segunda')))->toBe(['horas', 'ultima', 'trabajos']);
});

it('lee todas las plantillas del repositorio', function () {
    $archivos = glob(dirname(__DIR__, 4).'/plantillas/*/v*.json');

    expect($archivos)->not->toBe([]);

    foreach ($archivos as $archivo) {
        $plantilla = Plantilla::desde(json_decode((string) file_get_contents($archivo), true, flags: JSON_THROW_ON_ERROR));
        expect("{$plantilla->clave}/v{$plantilla->version}.json")->toBe(basename(dirname($archivo)).'/'.basename($archivo));
    }
});

it('rechaza una plantilla mal escrita', function (Closure $danar, string $mensaje) {
    $datos = PlantillaExamenFactory::definicion();
    $danar($datos);

    expect(fn () => Plantilla::desde($datos))->toThrow(PlantillaInvalida::class, $mensaje);
})->with([
    'sin borrador' => [function (array &$d) {
        unset($d['borrador']);
    }, 'borrador'],
    'sin secciones' => [function (array &$d) {
        $d['secciones'] = [];
    }, 'no tiene secciones'],
    'campo repetido' => [function (array &$d) {
        $d['secciones'][1]['bloques'][0]['campos'][0]['clave'] = 'oido';
    }, 'repetido'],
    'tipo inexistente' => [function (array &$d) {
        $d['secciones'][0]['bloques'][0]['campos'][0]['tipo'] = 'magia';
    }, 'tipo que no existe'],
    'propiedad mal escrita' => [function (array &$d) {
        $d['secciones'][0]['bloques'][0]['campos'][0]['obligatoria'] = true;
    }, 'obligatoria'],
    'lista inexistente' => [function (array &$d) {
        $d['secciones'][0]['bloques'][0]['campos'][0]['opciones'] = 'otra';
    }, 'lista que no existe'],
    'condición a un valor que no existe' => [function (array &$d) {
        $d['secciones'][0]['bloques'][0]['campos'][1]['si']['valor'] = 'raro';
    }, 'campo o un valor que no existe'],
    'filas sin columnas' => [function (array &$d) {
        $d['secciones'][1]['bloques'][0]['campos'][2]['columnas'] = [];
    }, 'necesita columnas'],
]);

it('limpia las respuestas: solo campos de la plantilla, en su orden, sin vacíos y con números', function () {
    $plantilla = Plantilla::desde(PlantillaExamenFactory::definicion());

    expect(Respuestas::limpiar($plantilla, [
        'horas' => ' 8.0 ', 'intruso' => 'x', 'oido' => ' normal ', 'oido_cual' => '   ',
        'riesgos' => ['vibracion', 'ruido', 'ruido'],
        'trabajos' => [['empresa' => ' Acme ', 'otra' => 1], ['empresa' => '', 'estado' => null]],
    ]))->toBe([
        'oido' => 'normal',
        'riesgos' => ['ruido', 'vibracion'],
        'horas' => 8,
        'trabajos' => [['empresa' => 'Acme']],
    ]);
});

it('un campo condicional solo se exige y se conserva si aplica', function () {
    $plantilla = Plantilla::desde(PlantillaExamenFactory::definicion());

    expect(ReglasValidacion::para($plantilla, ['oido' => 'normal'], cierre: true))->not->toHaveKey('oido_cual')
        ->and(ReglasValidacion::para($plantilla, ['oido' => 'anormal'], cierre: true)['oido_cual'])->toContain('required', 'max:20')
        ->and(ReglasValidacion::para($plantilla, ['oido' => 'anormal'], cierre: false)['oido_cual'])->not->toContain('required')
        ->and(Respuestas::soloLasQueAplican($plantilla, ['oido' => 'normal', 'oido_cual' => 'algo']))->toBe(['oido' => 'normal']);
});

it('escribe cada respuesta como se lee', function () {
    $campos = Plantilla::desde(PlantillaExamenFactory::definicion())->campos;

    expect($campos['oido']->texto('anormal'))->toBe('Anormal')
        ->and($campos['riesgos']->texto(['ruido', 'vibracion']))->toBe('Ruido, Vibracion')
        ->and($campos['horas']->texto(0))->toBe('0')
        ->and($campos['horas']->texto(7.5))->toBe('7,5')
        ->and($campos['ultima']->texto('2024-03-12'))->toBe('12/03/2024')
        ->and($campos['oido']->texto(null))->toBeNull();
});

describe('componentes propios y sugerencias (HC-F3-03)', function () {
    it('lee los componentes, la sección donde va cada uno y los campos con sugerencia', function () {
        $plantilla = Plantilla::desde(PlantillaExamenFactory::definicionAudiometria());

        expect($plantilla->widgets)->toBe(['equipo' => 'examen', 'umbrales' => 'umbrales', 'resultados_audiometria' => 'umbrales', 'comparacion_base' => 'umbrales'])
            ->and($plantilla->tiene(Widget::Umbrales))->toBeTrue()
            ->and($plantilla->secciones['umbrales']['bloques'][0]['campos'])->toBe([])
            ->and($plantilla->campoCon(Sugerencia::NuevaBase)?->clave)->toBe('nueva_base')
            ->and($plantilla->campoCon(Sugerencia::ClasificacionDerecho)?->clave)->toBe('oido_derecho')
            ->and(Plantilla::desde(PlantillaExamenFactory::definicion())->campoCon(Sugerencia::NuevaBase))->toBeNull();
    });

    it('rechaza componentes y sugerencias mal escritos', function (Closure $danar, string $mensaje) {
        $datos = PlantillaExamenFactory::definicionAudiometria();
        $danar($datos);

        expect(fn () => Plantilla::desde($datos))->toThrow(PlantillaInvalida::class, $mensaje);
    })->with([
        'componente inexistente' => [function (array &$d) {
            $d['secciones'][0]['bloques'][0]['widget'] = 'radar';
        }, 'componente que no existe'],
        'componente repetido' => [function (array &$d) {
            $d['secciones'][1]['bloques'][1]['widget'] = 'umbrales';
        }, 'repetido'],
        'resultados sin umbrales' => [function (array &$d) {
            $d['secciones'][1]['bloques'][0]['widget'] = 'equipo';
            unset($d['secciones'][0]['bloques'][0]['widget']);
        }, 'necesitan el bloque de umbrales'],
        'sugerencia inexistente' => [function (array &$d) {
            $d['secciones'][2]['bloques'][0]['campos'][0]['sugerencia'] = 'adivinar';
        }, 'sugerencia que no existe'],
        'sugerencia en un campo que no es de opción' => [function (array &$d) {
            $d['secciones'][0]['bloques'][0]['campos'][0]['sugerencia'] = 'nueva_base';
        }, 'Solo un campo de opción'],
        'opciones que no son las de la regla' => [function (array &$d) {
            $d['secciones'][2]['bloques'][0]['campos'][2]['opciones'] = [['valor' => 'normal_bilateral', 'texto' => 'Normal']];
        }, 'deben ser las de la sugerencia interpretacion'],
        'clave de un componente propio' => [function (array &$d) {
            $d['secciones'][0]['bloques'][0]['campos'][0]['clave'] = 'diagnosticos';
        }, 'es de un componente propio'],
        'la misma sugerencia en dos campos' => [function (array &$d) {
            $d['secciones'][2]['bloques'][0]['campos'][1]['sugerencia'] = 'clasificacion_derecho';
        }, 'Una sugerencia solo puede ir en un campo'],
    ]);
});

describe('VHI-10 (HC-F4-01)', function () {
    $voz = fn () => json_decode((string) file_get_contents(dirname(__DIR__, 4).'/plantillas/voz/v1.json'), true);

    it('la v3 de Voz lleva las preguntas en la numeración de SIMEON (HC-F4-02)', function () {
        $v3 = Plantilla::desde(json_decode((string) file_get_contents(dirname(__DIR__, 4).'/plantillas/voz/v3.json'), true));

        expect(array_map(fn ($p) => $p['dominio']->value, $v3->preguntasVhi10()))->toBe([
            1 => 'funcional', 2 => 'funcional', 3 => 'fisico', 4 => 'emocional', 5 => 'fisico',
            6 => 'fisico', 7 => 'emocional', 8 => 'funcional', 9 => 'funcional', 10 => 'funcional',
        ])->and($v3->preguntasVhi10()[3]['texto'])->toBe('La gente le pregunta: «¿Qué le pasa en la voz?»')
            ->and($v3->campos['proteccion_frecuencia']->obligatorio)->toBeFalse();
    });

    it('Tamiz v5 no repite la fuente de la exposición, que ya está en la orden', function () {
        $campos = Plantilla::desde(json_decode((string) file_get_contents(dirname(__DIR__, 4).'/plantillas/tamiz/v5.json'), true))->campos;

        expect($campos)->not->toHaveKey('fuente_informacion')
            ->and($campos['incluir_escalas_informe']->impreso)->toBeFalse()
            ->and($campos['nueva_base']->impreso)->toBeTrue();
    });

    it('lee las preguntas con su número y su dominio', function () use ($voz) {
        $preguntas = Plantilla::desde($voz())->preguntasVhi10();

        expect(array_keys($preguntas))->toBe(range(1, 10))
            ->and(array_count_values(array_map(fn ($p) => $p['dominio']->value, $preguntas)))->toBe(['funcional' => 5, 'fisico' => 3, 'emocional' => 2])
            ->and(Plantilla::desde(PlantillaExamenFactory::definicion())->preguntasVhi10())->toBe([]);
    });

    it('rechaza un cuestionario mal escrito', function (Closure $danar, string $mensaje) use ($voz) {
        $datos = $voz();
        $danar($datos['secciones'][4]['bloques']);

        expect(fn () => Plantilla::desde($datos))->toThrow(PlantillaInvalida::class, $mensaje);
    })->with([
        'faltan preguntas' => [function (array &$b) {
            array_pop($b[0]['preguntas']);
        }, 'sus 10 preguntas'],
        'dominio inexistente' => [function (array &$b) {
            $b[0]['preguntas'][3]['dominio'] = 'social';
        }, 'texto y dominio'],
        'preguntas en otro bloque' => [function (array &$b) {
            $b[1]['preguntas'] = [];
        }, 'Solo el bloque del VHI-10'],
        'resultado sin cuestionario' => [function (array &$b) {
            unset($b[0]);
        }, 'necesitan el bloque de vhi10'],
        'junto con los umbrales' => [function (array &$b) {
            $b[] = ['titulo' => 'Umbrales', 'widget' => 'umbrales'];
        }, 'a la vez los umbrales y el VHI-10'],
    ]);
});

describe('certificado de la empresa (HC-F5-01)', function () {
    $leer = fn (string $archivo) => json_decode((string) file_get_contents(dirname(__DIR__, 4).'/plantillas/'.$archivo), true);

    it('las últimas plantillas dicen qué resultado ve la empresa con cada opción', function () use ($leer) {
        $resultados = fn (string $archivo) => array_map(fn ($r) => $r->value, Plantilla::desde($leer($archivo))->campoDelCertificado(DatoCertificado::Resultado)->resultados);

        expect($resultados('tamiz/v5.json'))->toBe(['normal_bilateral' => 'normal', 'descenso_unilateral' => 'anormal', 'descenso_bilateral' => 'anormal'])
            ->and($resultados('voz/v4.json'))->toBe(['normal' => 'normal', 'anormal' => 'anormal', 'no_concluyente' => 'no_concluyente'])
            ->and(Plantilla::desde($leer('tamiz/v5.json'))->campoDelCertificado(DatoCertificado::Restricciones)?->clave)->toBe('restricciones')
            ->and(Plantilla::desde($leer('tamiz/v3.json'))->campoDelCertificado(DatoCertificado::Resultado))->toBeNull();
    });

    it('rechaza un certificado mal escrito', function (array $cambios, string $mensaje) {
        $datos = PlantillaExamenFactory::definicion();
        $campo = &$datos['secciones'][0]['bloques'][0]['campos'][0];
        $campo = [...$campo, 'certificado' => 'resultado', 'resultados' => ['normal' => 'normal', 'anormal' => 'anormal'], ...$cambios];

        expect(fn () => Plantilla::desde($datos))->toThrow(PlantillaInvalida::class, $mensaje);
    })->with([
        'dato inexistente' => [['certificado' => 'diagnostico'], 'un dato que no existe'],
        'sin resultados' => [['resultados' => null], 'Revise el certificado'],
        'campo opcional' => [['obligatorio' => false], 'opción obligatoria'],
        'opción sin resultado' => [['resultados' => ['normal' => 'normal']], 'cubrir exactamente sus opciones'],
        'resultado inexistente' => [['resultados' => ['normal' => 'bien', 'anormal' => 'anormal']], 'un resultado que no existe'],
        'restricciones en una opción' => [['certificado' => 'restricciones', 'resultados' => null], 'en un texto_largo'],
    ]);
});
