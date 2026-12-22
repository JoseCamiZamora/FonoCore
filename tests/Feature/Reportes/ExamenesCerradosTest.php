<?php

use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\Rol;
use App\Exports\ExamenesCerradosExport;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Livewire\Reportes\ExamenesCerrados;
use App\Models\Orden;
use App\Models\User;
use App\Support\Reportes\FiltroExamenesCerrados;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * HC-F5-02: listado de exámenes cerrados y su Excel.
 */

beforeEach(function () {
    Storage::fake('local');
    Queue::fake([GenerarDocumentosExamenJob::class]);
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();
    $this->travelTo('2026-12-15 11:18:00');

    $profesional = profesionalConFirma();
    $this->voz = historiaCerrada('voz', $profesional);
    $this->tamiz = historiaCerrada('tamiz', $profesional);
    // Cerrado el último minuto del 30 de noviembre en Bogotá (ya es diciembre en UTC), de un independiente.
    DB::table('examenes')->where('id', $this->tamiz->id)->update(['cerrado_en' => '2026-11-30 23:59:30-05']);
    DB::table('ordenes')->where('id', $this->tamiz->orden_id)->update(['empresa_convenio_id' => null, 'empresa_usuaria_id' => null]);
    Orden::factory()->conTamiz()->create(); // Sin cerrar: no sale nunca.

    $this->ids = fn (array $filtros) => FiltroExamenesCerrados::desde($filtros)->consulta()->pluck('id')->all();
    $this->actingAs(User::factory()->create()->assignRole(Rol::Registrador->value));
});

it('filtra por día de cierre en hora de Colombia, convenio, usuaria y examen', function () {
    [$voz, $tamiz, $empresa] = [$this->voz->id, $this->tamiz->id, (string) $this->voz->orden->empresa_convenio_id];

    expect(($this->ids)([]))->toBe([$voz, $tamiz])
        ->and(($this->ids)(['desde' => '2026-12-01', 'hasta' => '2026-12-15']))->toBe([$voz])
        ->and(($this->ids)(['desde' => '2026-11-30', 'hasta' => '2026-11-30']))->toBe([$tamiz])
        ->and(($this->ids)(['convenio' => $empresa]))->toBe([$voz])
        ->and(($this->ids)(['convenio' => 'independientes']))->toBe([$tamiz])
        ->and(($this->ids)(['usuaria' => $empresa, 'examen' => (string) $this->tamiz->tipo_examen_id]))->toBe([]);
});

it('la pantalla abre en el mes en curso, no muestra resultados y exporta lo que se buscó', function () {
    Livewire::test(ExamenesCerrados::class)
        ->assertSet('desde', '2026-12-01')
        ->assertSee($this->voz->orden->paciente->nombre_completo)
        ->assertDontSee($this->tamiz->orden->paciente->nombre_completo)
        ->assertDontSee('SECRETO')
        ->assertDontSee('Anormal')
        ->set('desde', '2026-12-10')->set('hasta', '2026-12-01')
        ->call('buscar')
        ->assertHasErrors(['hasta'])
        ->set('desde', '2026-11-01')->set('hasta', '2026-11-30')->set('convenio', 'independientes')
        ->call('buscar')
        ->assertHasNoErrors()
        ->assertSee('1 examen')
        ->assertSee('Independiente')
        ->assertSee(e(route('reportes.examenes-cerrados.excel', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'convenio' => 'independientes'])), false);
});

it('el Excel trae texto: conserva los ceros y no ejecuta fórmulas', function () {
    DB::table('pacientes')->where('id', $this->voz->orden->paciente_id)->update(['primer_nombre' => '=1+1', 'numero_documento' => '00123']);
    $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($ruta, app(Excel::class)->raw(new ExamenesCerradosExport(FiltroExamenesCerrados::desde(['desde' => '2026-12-01'])), Excel::XLSX));
    $hoja = IOFactory::createReader('Xlsx')->load($ruta)->getActiveSheet();
    unlink($ruta);

    expect($hoja->getHighestRow())->toBe(2)
        ->and($hoja->getCell('D2')->getValue())->toBe('00123')
        ->and($hoja->getCell('B2')->getValue())->toBe($this->voz->orden->numero)
        ->and($hoja->getCell('E2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($hoja->getCell('E2')->getValue())->toStartWith('=1+1')
        ->and(json_encode($hoja->toArray(), JSON_UNESCAPED_UNICODE))->not->toContain('SECRETO')->not->toContain('Anormal');
});

it('lo abren el Registrador y la profesional; el Super admin y la empresa no', function (Rol $rol, int $estado) {
    $this->actingAs(User::factory()->create()->assignRole($rol->value));

    $this->get(route('reportes.examenes-cerrados'))->assertStatus($estado);
    $this->get(route('reportes.examenes-cerrados.excel', ['desde' => '2026-12-01']))->assertStatus($estado);
})->with([[Rol::Registrador, 200], [Rol::Profesional, 200], [Rol::SuperAdmin, 403], [Rol::Empresa, 403]]);

it('el Excel rechaza filtros mal escritos', function () {
    $this->getJson(route('reportes.examenes-cerrados.excel', ['desde' => 'ayer', 'convenio' => '1 or 1=1']))->assertJsonValidationErrors(['desde', 'convenio']);
});

it('la profesional abre la historia desde el renglón; el Registrador solo la ficha del paciente', function () {
    $historia = route('hc.ver', $this->voz);
    $ficha = route('pacientes.editar', $this->voz->orden->paciente);

    Livewire::test(ExamenesCerrados::class)->assertSeeHtml($ficha)->assertDontSeeHtml($historia)->assertDontSee('Acciones');

    $this->actingAs(User::factory()->create()->assignRole(Rol::Profesional->value));
    Livewire::test(ExamenesCerrados::class)->assertSeeHtml($ficha)->assertSeeHtml($historia);
});
