<?php

use App\View\Components\Audiograma;
use Illuminate\Support\Facades\Blade;

it('ubica 250 Hz en el borde izquierdo y 8000 Hz en el derecho, en escala logarítmica', function () {
    $audiograma = new Audiograma;

    expect($audiograma->x(250))->toBe((float) $audiograma->izquierda())
        ->and($audiograma->x(8000))->toBe((float) $audiograma->derecha());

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
