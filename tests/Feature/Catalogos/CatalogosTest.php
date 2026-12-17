<?php

use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\TipoEvaluacion;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\CatalogosEjemploSeeder;

it('busca por nombre sin importar tildes ni mayúsculas', function () {
    $this->seed(CatalogosEjemploSeeder::class);

    expect(Cie10::buscar('DISFONIA')->pluck('codigo')->all())->toBe(['R490'])
        ->and(Cie10::buscar('oído')->pluck('codigo')->all())->toBe(['H833']);
});

it('busca por palabras sueltas, en cualquier orden', function () {
    $this->seed(CatalogosEjemploSeeder::class);

    expect(Cie10::buscar('oido  ruido')->pluck('codigo')->all())->toBe(['H833'])
        ->and(Cie10::buscar('ruido disfonia')->count())->toBe(0);
});

it('busca por inicio de código', function () {
    $this->seed(CatalogosEjemploSeeder::class);

    expect(Cie10::buscar('h9')->orderBy('codigo')->pluck('codigo')->all())->toBe(['H903', 'H931']);
});

it('trata los comodines del usuario como texto literal', function () {
    $this->seed(CatalogosEjemploSeeder::class);

    expect(Cie10::buscar('%')->count())->toBe(0)
        ->and(Cie10::buscar('_')->count())->toBe(0);
});

it('filtra los registros inactivos', function () {
    $this->seed(CatalogosEjemploSeeder::class);
    Cie10::where('codigo', 'R490')->update(['activo' => false]);

    expect(Cie10::activos()->buscar('disfonia')->count())->toBe(0);
});

it('carga los tipos de evaluación y los énfasis de fonoaudiología, sin pisar ediciones', function () {
    $this->seed(CatalogosBaseSeeder::class);
    TipoEvaluacion::where('codigo', 'periodico')->update(['nombre' => 'Periódico (editado)']);

    $this->seed(CatalogosBaseSeeder::class);

    expect(TipoEvaluacion::count())->toBe(7)
        ->and(TipoEvaluacion::where('codigo', 'periodico')->sole()->nombre)->toBe('Periódico (editado)')
        ->and(Enfasis::orderBy('orden')->pluck('nombre')->all())->toBe(['Sistema Auditivo', 'Sistema Fonatorio']);
});

it('marca los datos de ejemplo como tales', function () {
    $this->seed(CatalogosEjemploSeeder::class);

    expect(Cie10::where('fuente', '<>', CatalogosEjemploSeeder::FUENTE)->count())->toBe(0);
});
