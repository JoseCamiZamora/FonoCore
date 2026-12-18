<?php

use App\Models\Catalogos\Cie11;
use App\Support\Catalogos\ManifiestoCatalogos;
use Database\Seeders\CatalogosOficialesSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;

const DIRECTORIO_OFICIALES_PRUEBAS = __DIR__.'/../../../storage/framework/testing/catalogos-oficiales';

/** Un zip con la misma estructura que el de la OMS (SimpleTabulation-ICD-11-MMS-es.zip). */
function zipCie11DePrueba(): string
{
    File::ensureDirectoryExists(DIRECTORIO_OFICIALES_PRUEBAS);
    $ruta = DIRECTORIO_OFICIALES_PRUEBAS.'/SimpleTabulation-ICD-11-MMS-es.zip';
    $fila = fn (string $codigo, string $es, string $en, string $capitulo) => implode("\t", [
        'http://id.who.int/icd/entity/1', 'http://id.who.int/icd/release/11/mms/'.crc32($codigo), $codigo, '', $en, $es,
        'category', '1', 'False', $capitulo, '', 'True', '',
    ]);

    $zip = new ZipArchive;
    $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('SimpleTabulation-ICD-11-MMS-es.txt', implode("\n", [
        "Foundation URI\tLinearization URI\tCode\tBlockId\tTitleEN\tTitle\tClassKind\tDepthInKind\tIsResidual\tChapterNo\tBrowserLink\tisLeaf\tPrimary tabulation",
        $fila('AB37', '"- - Efectos del ruido en el oído interno"', '"x"', '10'),
        $fila('MA82.1', '"- - - - Disfonía"', '"x"', '21'),
        $fila('QA47.6', '"- - - -"', '"- - - - Multiple other than twins, born in hospital"', '24'),
    ]));
    $zip->close();

    return $ruta;
}

function convertirCie11DePrueba(): PendingCommand
{
    return test()->artisan('catalogos:convertir', [
        'fuente-oficial' => 'cie11',
        'archivo' => zipCie11DePrueba(),
        '--fuente' => 'OMS - prueba',
        '--version-fuente' => '2026-01',
        '--destino' => DIRECTORIO_OFICIALES_PRUEBAS.'/salida',
    ]);
}

/** Corre el seeder por db:seed (como en cada entorno), leyendo el manifiesto de la carpeta de prueba. */
function sembrarOficialesDePrueba(): void
{
    $seeder = new CatalogosOficialesSeeder;
    $seeder->directorio = DIRECTORIO_OFICIALES_PRUEBAS.'/salida';
    app()->instance(CatalogosOficialesSeeder::class, $seeder);

    test()->seed(CatalogosOficialesSeeder::class);
}

afterEach(fn () => File::deleteDirectory(DIRECTORIO_OFICIALES_PRUEBAS));

describe('catalogos:convertir', function () {
    it('convierte el archivo de la OMS en CSV y registra su procedencia en el manifiesto', function () {
        convertirCie11DePrueba()
            ->expectsOutputToContain('quedan con su título oficial en inglés): QA47.6')
            ->assertSuccessful();

        $salida = DIRECTORIO_OFICIALES_PRUEBAS.'/salida';
        $entrada = (new ManifiestoCatalogos($salida))->entradas()[0];

        expect(file($salida.'/cie11.csv', FILE_IGNORE_NEW_LINES))->toBe([
            'codigo,nombre,uri,capitulo,es_hoja,es_residual',
            'AB37,"Efectos del ruido en el oído interno",http://id.who.int/icd/release/11/mms/'.crc32('AB37').',10,true,false',
            'MA82.1,Disfonía,http://id.who.int/icd/release/11/mms/'.crc32('MA82.1').',21,true,false',
            'QA47.6,"Multiple other than twins, born in hospital",http://id.who.int/icd/release/11/mms/'.crc32('QA47.6').',24,true,false',
        ])->and($entrada)->toMatchArray([
            'catalogo' => 'cie11',
            'archivo' => 'cie11.csv',
            'registros' => 3,
            'sha256' => hash_file('sha256', $salida.'/cie11.csv'),
            'fuente' => 'OMS - prueba',
            'version_fuente' => '2026-01',
        ])->and($entrada['origen']['sha256'])->toBe(hash_file('sha256', DIRECTORIO_OFICIALES_PRUEBAS.'/SimpleTabulation-ICD-11-MMS-es.zip'));
    });

    it('exige fuente y versión, y una fuente conocida', function () {
        $this->artisan('catalogos:convertir', ['fuente-oficial' => 'cie11', 'archivo' => zipCie11DePrueba()])
            ->expectsOutputToContain('--fuente y --version-fuente')
            ->assertFailed();

        $this->artisan('catalogos:convertir', ['fuente-oficial' => 'ciuo08', 'archivo' => zipCie11DePrueba(), '--fuente' => 'x', '--version-fuente' => 'x'])
            ->expectsOutputToContain('Opciones: cie10, cie11, cuoc, eps, arl, afp, tipos-documento, paises, sexos, grupos-etnicos, divipola')
            ->assertFailed();
    });
});

describe('CatalogosOficialesSeeder', function () {
    it('carga los CSV del manifiesto y no repite la carga si la versión ya está', function () {
        convertirCie11DePrueba()->assertSuccessful();

        sembrarOficialesDePrueba();
        $primeraCarga = Cie11::where('codigo', 'AB37')->sole()->importado_en;

        sembrarOficialesDePrueba();

        expect(Cie11::count())->toBe(3)
            ->and(Cie11::where('codigo', 'AB37')->sole()->importado_en->equalTo($primeraCarga))->toBeTrue();
    });

    it('inactiva, sin borrar, lo que no viene en la fuente oficial', function () {
        Cie11::create(['codigo' => 'ZZ99', 'nombre' => 'Retirado', 'uri' => 'http://id.who.int/icd/release/11/mms/9', 'capitulo' => '01', 'es_hoja' => true, 'es_residual' => false]);
        convertirCie11DePrueba()->assertSuccessful();

        sembrarOficialesDePrueba();

        expect(Cie11::where('codigo', 'ZZ99')->sole()->activo)->toBeFalse()
            ->and(Cie11::activos()->count())->toBe(3);
    });

    it('se niega a cargar un CSV modificado a mano', function () {
        convertirCie11DePrueba()->assertSuccessful();
        file_put_contents(DIRECTORIO_OFICIALES_PRUEBAS.'/salida/cie11.csv', "\nZZ00,Inventado,http://id.who.int/icd/release/11/mms/1,01,true,false\n", FILE_APPEND);

        sembrarOficialesDePrueba();
    })->throws(RuntimeException::class, 'no coincide con su SHA-256');
});

it('mantiene íntegros los catálogos oficiales del repositorio', function () {
    $manifiesto = new ManifiestoCatalogos(ManifiestoCatalogos::directorio());
    $entradas = collect($manifiesto->entradas())->keyBy('catalogo');

    expect($entradas->keys()->all())->toBe(['cie10', 'cie11', 'cuoc', 'cuoc-denominaciones', 'eps', 'arl', 'afp', 'tipos-documento', 'paises', 'sexos', 'grupos-etnicos', 'departamentos', 'municipios']);

    foreach ($entradas as $entrada) {
        $ruta = $manifiesto->rutaCsv($entrada['archivo']);
        $lineas = count(file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) - 1;

        expect(hash_file('sha256', $ruta))->toBe($entrada['sha256'], "SHA-256 de {$entrada['archivo']}")
            ->and($lineas)->toBe($entrada['registros'], "registros de {$entrada['archivo']}")
            ->and($entrada['fuente'])->not->toBeEmpty()
            ->and($entrada['version_fuente'])->not->toBeEmpty()
            ->and($entrada['url'])->toStartWith('https://');
    }
});
