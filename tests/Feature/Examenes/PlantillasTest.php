<?php

use App\Actions\Examenes\PublicarPlantillas;
use App\Domain\Plantillas\PlantillaInvalida;
use App\Models\PlantillaExamen;
use App\Support\Examenes\RevisionRespuestas;
use Database\Factories\OrdenFactory;
use Database\Factories\PlantillaExamenFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->carpeta = storage_path('framework/testing/plantillas-'.uniqid());
    $this->escribir = function (string $archivo, array $datos) {
        File::ensureDirectoryExists(dirname("{$this->carpeta}/{$archivo}"));
        File::put("{$this->carpeta}/{$archivo}", (string) json_encode($datos));
    };
});

afterEach(fn () => File::deleteDirectory($this->carpeta));

/** Se pide por tipo y versión: sin un orden explícito, PostgreSQL puede devolver cualquier plantilla. */
function tamizV1(): PlantillaExamen
{
    return PlantillaExamen::where('tipo_examen_id', OrdenFactory::tipoExamen('tamiz')->id)->where('version', 1)->sole();
}

it('publica las plantillas del repositorio una sola vez', function () {
    $this->seed(CatalogosBaseSeeder::class);

    $this->artisan('plantillas:publicar')->expectsOutputToContain('tamiz v1')->assertSuccessful();
    $this->artisan('plantillas:publicar')->expectsOutputToContain('No hay versiones nuevas')->assertSuccessful();

    expect(PlantillaExamen::count())->toBe(count(glob(base_path('plantillas/*/v*.json')) ?: []));
});

it('la plantilla guardada en la base conserva el orden de secciones, campos y opciones', function () {
    $this->seed(CatalogosBaseSeeder::class);
    app(PublicarPlantillas::class)();

    $plantilla = tamizV1()->plantilla();

    expect(array_keys($plantilla->secciones))->toBe(['exposicion', 'antecedentes', 'examen'])
        ->and(array_keys($plantilla->campos['fuente_informacion']->opciones))->toBe(['trabajador', 'empresa', 'desconoce']);
});

it('exige los 22 antecedentes de Tamiz', function () {
    $this->seed(CatalogosBaseSeeder::class);
    app(PublicarPlantillas::class)();
    $pendientes = RevisionRespuestas::pendientes(tamizV1()->plantilla(), ['personal_otro' => 'positivo']);

    // 22 antecedentes menos el respondido, más «¿Cuál otro?», que ahora aplica.
    expect($pendientes['antecedentes'])->toHaveCount(22)->toHaveKey('personal_otro_cual');
});

it('una versión publicada no cambia: un cambio es la versión siguiente', function () {
    OrdenFactory::tipoExamen('tamiz');
    ($this->escribir)('tamiz/v1.json', $datos = PlantillaExamenFactory::definicion());
    $publicar = fn () => app(PublicarPlantillas::class)($this->carpeta);

    expect($publicar())->toBe(['tamiz v1']);

    $datos['secciones'][0]['titulo'] = 'Otro título';
    ($this->escribir)('tamiz/v1.json', $datos);
    ($this->escribir)('tamiz/v2.json', ['version' => 2] + $datos);
    expect($publicar)->toThrow(PlantillaInvalida::class, 'cambió después de publicado')
        ->and(PlantillaExamen::count())->toBe(1);

    ($this->escribir)('tamiz/v1.json', PlantillaExamenFactory::definicion());
    expect($publicar())->toBe(['tamiz v2'])
        ->and(PlantillaExamen::vigente(OrdenFactory::tipoExamen('tamiz')->id)?->version)->toBe(2)
        ->and(fn () => PlantillaExamen::firstOrFail()->update(['version' => 9]))->toThrow(LogicException::class)
        ->and(fn () => PlantillaExamen::firstOrFail()->delete())->toThrow(LogicException::class);
});

it('se detiene si el archivo no corresponde a su carpeta, a su nombre o a un examen', function (string $archivo, string $mensaje) {
    OrdenFactory::tipoExamen('tamiz');
    ($this->escribir)($archivo, ['clave' => dirname($archivo) === 'otro' ? 'otro' : 'tamiz'] + PlantillaExamenFactory::definicion());

    expect(fn () => app(PublicarPlantillas::class)($this->carpeta))->toThrow(PlantillaInvalida::class, $mensaje);
})->with([
    'otra versión' => ['tamiz/v2.json', 'no coinciden'],
    'otra carpeta' => ['voz/v1.json', 'no coinciden'],
    'examen que no existe' => ['otro/v1.json', 'no existe el tipo de examen'],
]);

it('en producción solo cuenta la última versión aprobada', function () {
    $aprobada = PlantillaExamen::factory()->create();
    $borrador = PlantillaExamen::factory()->create(['version' => 2, 'es_borrador' => true]);

    expect(PlantillaExamen::vigente($aprobada->tipo_examen_id)?->id)->toBe($borrador->id);
    config(['clinico.permitir_plantilla_borrador' => false]);
    expect(PlantillaExamen::vigente($aprobada->tipo_examen_id)?->id)->toBe($aprobada->id);
});
