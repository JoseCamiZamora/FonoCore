<?php

use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Eps;
use Illuminate\Support\Facades\File;

const DIRECTORIO_CSV_PRUEBAS = __DIR__.'/../../../storage/framework/testing/catalogos';

function csvTemporal(string $contenido): string
{
    File::ensureDirectoryExists(DIRECTORIO_CSV_PRUEBAS);
    $ruta = DIRECTORIO_CSV_PRUEBAS.'/'.uniqid('catalogo_', true).'.csv';
    file_put_contents($ruta, $contenido);

    return $ruta;
}

function importar(string $catalogo, string $ruta, array $opciones = [])
{
    return test()->artisan('catalogos:importar', [
        'catalogo' => $catalogo,
        'archivo' => $ruta,
        '--fuente' => 'Fuente de prueba',
        '--version-fuente' => '2026-12',
        ...$opciones,
    ]);
}

afterEach(fn () => File::deleteDirectory(DIRECTORIO_CSV_PRUEBAS));

it('importa un catálogo con trazabilidad de fuente y versión', function () {
    importar('cie10', csvTemporal("codigo,nombre\nh833,Efectos del ruido sobre el oído interno\nR490,Disfonía\n"))
        ->assertSuccessful();

    $registro = Cie10::where('codigo', 'H833')->sole();

    expect(Cie10::count())->toBe(2)
        ->and($registro->fuente)->toBe('Fuente de prueba')
        ->and($registro->version_fuente)->toBe('2026-12')
        ->and($registro->importado_en)->not->toBeNull()
        ->and($registro->activo)->toBeTrue();
});

it('es idempotente: reimportar actualiza sin duplicar', function () {
    importar('cie10', csvTemporal("codigo,nombre\nR490,Disfonia\n"))->assertSuccessful();
    importar('cie10', csvTemporal("codigo,nombre\nR490,Disfonía\n"))->assertSuccessful();

    expect(Cie10::count())->toBe(1)
        ->and(Cie10::sole()->nombre)->toBe('Disfonía');
});

it('no escribe nada si una sola fila es inválida', function () {
    importar('cie10', csvTemporal("codigo,nombre\nR490,Disfonía\n,Sin código\nR490,Repetido\n"))
        ->expectsOutputToContain('2 error(es)')
        ->assertFailed();

    expect(Cie10::count())->toBe(0);
});

it('exige fuente y versión', function () {
    $this->artisan('catalogos:importar', ['catalogo' => 'cie10', 'archivo' => csvTemporal("codigo,nombre\nR490,Disfonía\n")])
        ->assertFailed();

    expect(Cie10::count())->toBe(0);
});

it('rechaza un catálogo desconocido y archivos sin encabezados correctos', function () {
    importar('inventado', csvTemporal("codigo,nombre\nA,B\n"))->assertFailed();
    importar('cie10', csvTemporal("cod,descripcion\nR490,Disfonía\n"))->assertFailed();

    expect(Cie10::count())->toBe(0);
});

it('desactiva, sin borrar, los códigos que ya no vienen en la fuente', function () {
    importar('cie10', csvTemporal("codigo,nombre\nR490,Disfonía\nH931,Tinnitus\n"))->assertSuccessful();
    importar('cie10', csvTemporal("codigo,nombre\nR490,Disfonía\n"), ['--desactivar-ausentes' => true])->assertSuccessful();

    expect(Cie10::count())->toBe(2)
        ->and(Cie10::where('codigo', 'H931')->sole()->activo)->toBeFalse()
        ->and(Cie10::where('codigo', 'R490')->sole()->activo)->toBeTrue();
});

it('en modo simulación no guarda nada', function () {
    importar('cie10', csvTemporal("codigo,nombre\nR490,Disfonía\n"), ['--simular' => true])
        ->expectsOutputToContain('Simulación')
        ->assertSuccessful();

    expect(Cie10::count())->toBe(0);
});

it('lee archivos en Windows-1252 separados por punto y coma', function () {
    $contenido = mb_convert_encoding("codigo;nombre;nit\nXEPS01;Salud Única;900123456\n", 'Windows-1252', 'UTF-8');

    importar('eps', csvTemporal($contenido), ['--delimitador' => ';', '--codificacion' => 'windows-1252'])
        ->assertSuccessful();

    expect(Eps::sole())
        ->codigo->toBe('XEPS01')
        ->nombre->toBe('Salud Única')
        ->nit->toBe('900123456');
});

it('lee el "CSV UTF-8" de Excel, que trae BOM', function () {
    importar('cie10', csvTemporal("\xEF\xBB\xBFcodigo,nombre\nR490,Disfonía\n"))->assertSuccessful();

    expect(Cie10::sole()->nombre)->toBe('Disfonía');
});

it('desactiva ausentes aunque las dos importaciones ocurran en el mismo segundo', function () {
    $this->freezeTime();

    importar('cie10', csvTemporal("codigo,nombre\n2266,Audiólogos\n0110,Oficiales\n"))->assertSuccessful();
    importar('cie10', csvTemporal("codigo,nombre\n2266,Audiólogos\n"), ['--desactivar-ausentes' => true])->assertSuccessful();

    expect(Cie10::where('codigo', '0110')->sole()->activo)->toBeFalse()
        ->and(Cie10::where('codigo', '2266')->sole()->activo)->toBeTrue();
});
