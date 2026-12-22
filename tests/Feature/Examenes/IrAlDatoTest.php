<?php

use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Examen\FormularioExamen;
use App\Models\Catalogos\Remision;
use App\Models\Orden;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\User;
use Database\Factories\OrdenFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Livewire;

/*
 * F5-11: desde «Revisar y cerrar» cada dato que falta lleva a su lugar. Con las plantillas vigentes del repositorio, así
 * que un campo o componente nuevo sin su data-dato hace fallar esta prueba.
 */

it('cada dato que falta tiene a dónde ir en su sección', function (string $tipo) {
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();

    $doctora = User::factory()->create()->assignRole(Rol::Profesional->value);
    $profesional = Profesional::factory()->for($doctora, 'usuario')->create();
    $tipoExamen = OrdenFactory::tipoExamen($tipo);
    $examen = Orden::factory()->conTamiz()->create()->examenes()->sole();
    $examen->forceFill([
        'tipo_examen_id' => $tipoExamen->id, 'estado' => EstadoExamen::EnProceso, 'profesional_id' => $profesional->id,
        'plantilla_id' => PlantillaExamen::vigente($tipoExamen->id)?->id, 'respuestas' => [], 'iniciado_en' => now(),
    ])->save();

    $pantalla = Livewire::actingAs($doctora)->test(FormularioExamen::class, ['examen' => $examen->fresh()]);

    if ($tipo === 'voz') {
        $pantalla->set('remisiones.'.Remision::where('codigo', 'voz_otorrino')->sole()->id.'.marcada', true);
    }

    $pendientes = array_filter($pantalla->viewData('pendientes'));
    expect($pendientes)->not->toBeEmpty();

    $revisar = $pantalla->call('irA', FormularioExamen::REVISAR)->html();

    foreach ($pendientes as $seccion => $datos) {
        $html = $pantalla->call('irA', $seccion)->html();

        foreach (array_keys($datos) as $dato) {
            expect($revisar)->toContain("irA('{$seccion}', '{$dato}')")
                ->and($html)->toContain("data-dato=\"{$dato}\"");
        }
    }
})->with(['tamiz', 'voz']);
