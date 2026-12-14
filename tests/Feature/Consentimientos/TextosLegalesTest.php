<?php

use App\Enums\TipoTextoLegal;
use App\Models\TextoLegal;
use Database\Seeders\TextosLegalesSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->carpeta = storage_path('framework/testing/textos-legales-'.uniqid());
    config(['consentimientos.carpeta_textos' => $this->carpeta]);
});

afterEach(fn () => File::deleteDirectory($this->carpeta));

function escribirTexto(string $tipo, int $version, string $texto, bool $borrador = false, string $titulo = 'Título'): void
{
    File::ensureDirectoryExists(test()->carpeta.'/'.$tipo);
    File::put(test()->carpeta."/{$tipo}/v{$version}.md", "---\r\ntitulo: {$titulo}\r\nborrador: ".($borrador ? 'true' : 'false')."\r\n---\r\n{$texto}\r\n");
}

it('publica cada versión una vez y la más alta es la vigente', function () {
    escribirTexto('consentimiento_examen', 1, "Primer párrafo.\n\nSegundo párrafo.", borrador: true);
    escribirTexto('autorizacion_datos', 1, 'Autorizo.');

    $this->seed(TextosLegalesSeeder::class);
    $this->seed(TextosLegalesSeeder::class);

    expect(TextoLegal::count())->toBe(2);

    escribirTexto('consentimiento_examen', 2, 'Versión aprobada.');
    $this->seed(TextosLegalesSeeder::class);

    $vigente = TextoLegal::vigente(TipoTextoLegal::ConsentimientoExamen);

    expect($vigente->version)->toBe(2)
        ->and($vigente->es_borrador)->toBeFalse()
        ->and(TextoLegal::where('version', 1)->where('tipo', 'consentimiento_examen')->sole()->parrafos())
        ->toBe(['Primer párrafo.', 'Segundo párrafo.']);
});

it('no deja cambiar una versión ya publicada', function () {
    escribirTexto('consentimiento_examen', 1, 'Texto original.');
    $this->seed(TextosLegalesSeeder::class);

    escribirTexto('consentimiento_examen', 1, 'Texto cambiado.');

    expect(fn () => $this->seed(TextosLegalesSeeder::class))->toThrow(RuntimeException::class, 'cambió después de publicado')
        ->and(TextoLegal::sole()->contenido)->toBe('Texto original.');
});

it('ignora los saltos de línea de Windows al calcular el hash', function () {
    escribirTexto('autorizacion_datos', 1, 'Igual.');
    $this->seed(TextosLegalesSeeder::class);

    File::put($this->carpeta.'/autorizacion_datos/v1.md', "---\ntitulo: Título\nborrador: false\n---\nIgual.\n");

    $this->seed(TextosLegalesSeeder::class);

    expect(TextoLegal::sole()->sha256)->toBe(hash('sha256', 'Igual.'));
});

it('rechaza un archivo sin encabezado completo o con un nombre no válido', function (string $nombre, string $contenido) {
    File::ensureDirectoryExists($this->carpeta.'/consentimiento_examen');
    File::put($this->carpeta.'/consentimiento_examen/'.$nombre, $contenido);

    expect(fn () => $this->seed(TextosLegalesSeeder::class))->toThrow(RuntimeException::class);
})->with([
    'sin encabezado' => ['v1.md', 'Solo texto'],
    'sin borrador' => ['v1.md', "---\ntitulo: X\n---\nTexto"],
    'sin texto' => ['v1.md', "---\ntitulo: X\nborrador: false\n---\n"],
    'nombre no válido' => ['v01.md', "---\ntitulo: X\nborrador: false\n---\nTexto"],
]);

it('los textos del repositorio se leen bien: hay una versión vigente de cada documento', function () {
    config(['consentimientos.carpeta_textos' => resource_path('textos-legales')]);

    $this->seed(TextosLegalesSeeder::class);

    foreach (TipoTextoLegal::cases() as $tipo) {
        expect(TextoLegal::vigente($tipo)?->parrafos())->not->toBeEmpty();
    }
});
