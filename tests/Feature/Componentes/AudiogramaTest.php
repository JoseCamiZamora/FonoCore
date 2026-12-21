<?php

use App\View\Components\Audiograma;
use Illuminate\Support\Facades\Blade;

it('ubica 250 Hz y 8000 Hz junto a los bordes, sin tocarlos, en escala logarítmica', function () {
    $audiograma = new Audiograma;

    // Separadas del borde para que sus símbolos no queden sobre la línea ni la etiqueta 250 sobre la de −10 dB.
    expect($audiograma->x(250))->toBe((float) ($audiograma->izquierda() + Audiograma::RELLENO_HORIZONTAL))
        ->and($audiograma->x(8000))->toBe((float) ($audiograma->derecha() - Audiograma::RELLENO_HORIZONTAL));

    // Cada octava ocupa el mismo ancho.
    $octava = $audiograma->x(500) - $audiograma->x(250);
    expect(round($audiograma->x(1000) - $audiograma->x(500), 2))->toBe(round($octava, 2))
        ->and(round($audiograma->x(8000) - $audiograma->x(4000), 2))->toBe(round($octava, 2));
});

it('dibuja −10 dB arriba y 120 dB abajo, como el audiograma clínico', function () {
    $audiograma = new Audiograma;

    expect($audiograma->y(-10))->toBe((float) $audiograma->arriba())
        ->and($audiograma->y(120))->toBe((float) $audiograma->abajo())
        ->and($audiograma->y(40))->toBeGreaterThan($audiograma->y(20));
});

it('omite las frecuencias sin dato', function () {
    $audiograma = new Audiograma(['izquierdo' => [250 => 10, 500 => null, 1000 => 20]]);

    expect(array_column($audiograma->puntos('izquierdo'), 'frecuencia'))->toBe([250, 1000])
        ->and($audiograma->puntos('derecho'))->toBe([]);
});

it('genera un SVG con un círculo por dato del oído derecho y una X por dato del izquierdo', function () {
    $svg = Blade::renderComponent(new Audiograma([
        'derecho' => [500 => 10, 1000 => 15, 2000 => 20],
        'izquierdo' => [500 => 15, 1000 => null, 2000 => 25],
    ]));

    expect($svg)->toStartWith('<svg')
        ->and(substr_count($svg, 'data-oido="derecho"'))->toBe(3)
        ->and(substr_count($svg, 'data-oido="izquierdo"'))->toBe(2)
        ->and(substr_count($svg, '<polyline'))->toBe(2);

    expect(simplexml_load_string($svg))->not->toBeFalse();
});

it('no dibuja trazos si no hay datos', function () {
    $svg = Blade::renderComponent(new Audiograma);

    expect($svg)->not->toContain('<polyline')
        ->and($svg)->not->toContain('data-oido=');
});

it('dibuja enmascarado con triángulo o cuadrado, y la no respuesta abajo, con flecha y sin unirla a la línea (HC-F3-03)', function () {
    $audiograma = new Audiograma([
        'derecho' => [500 => ['db' => 20, 'enmascarado' => true, 'no_respuesta' => false], 1000 => ['db' => null, 'enmascarado' => false, 'no_respuesta' => true], 2000 => ['db' => 30, 'enmascarado' => false, 'no_respuesta' => false]],
        'izquierdo' => [500 => ['db' => 25, 'enmascarado' => true, 'no_respuesta' => false]],
    ]);
    $svg = Blade::renderComponent($audiograma);

    expect($audiograma->puntos('derecho')[1])->toMatchArray(['frecuencia' => 1000, 'db' => Audiograma::DB_MAXIMO, 'no_respuesta' => true])
        ->and(substr_count($audiograma->trazo('derecho'), ','))->toBe(2)
        ->and(substr_count($svg, '<polygon'))->toBe(1)
        ->and(substr_count($svg, 'data-no-respuesta="1"'))->toBe(1)
        ->and(substr_count($svg, '<rect'))->toBe(3) // el fondo, el marco y el cuadrado del izquierdo
        ->and(simplexml_load_string($svg))->not->toBeFalse();
});
