<?php

use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Admin\Catalogos\GestionCatalogos;
use App\Livewire\Examen\FormularioExamen;
use App\Livewire\Examen\VerHistoria;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Models\Catalogos\Recomendacion;
use App\Models\Catalogos\Remision;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\RemisionExamen;
use App\Models\RespuestaVhi10;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use Database\Factories\OrdenFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * HC-F4-01: evaluación de la voz con la última plantilla del repositorio (plantillas/voz), VHI-10 y remisiones.
 */

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();
    $this->travelTo('2026-12-15 09:00:00');

    $this->doctora = User::factory()->create()->assignRole(Rol::Profesional->value);
    $profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $profesional->forceFill(['firma_ruta' => 'firmas/prueba.png', 'firma_sha256' => str_repeat('a', 64)])->save();

    $voz = OrdenFactory::tipoExamen('voz');
    $this->examen = Orden::factory()->conTamiz()->create()->examenes()->sole();
    $this->examen->forceFill([
        'tipo_examen_id' => $voz->id, 'estado' => EstadoExamen::EnProceso, 'profesional_id' => $profesional->id,
        'plantilla_id' => PlantillaExamen::vigente($voz->id)?->id, 'respuestas' => [], 'iniciado_en' => now(),
    ])->save();
    $this->examen = $this->examen->fresh();

    $this->otorrino = Remision::where('codigo', 'voz_otorrino')->sole();
    $this->foniatria = Remision::where('codigo', 'voz_foniatria')->sole();
    $this->cie11 = Cie11::create(['codigo' => 'MA82.0', 'nombre' => 'Disfonía', 'uri' => 'http://id.who.int/icd/prueba', 'capitulo' => '21', 'es_hoja' => true, 'es_residual' => false]);
    $this->cie10 = Cie10::create(['codigo' => 'R490', 'nombre' => 'DISFONIA']);

    $this->actingAs($this->doctora);
});

/** Respuestas válidas a todos los campos obligatorios, con la primera opción de cada uno. */
function respuestasVoz(Examen $examen): array
{
    $respuestas = [];
    foreach ($examen->plantilla->plantilla()->campos as $campo) {
        if ($campo->obligatorio && $campo->si === null) {
            $respuestas[$campo->clave] = $campo->opciones !== [] ? array_key_first($campo->opciones) : 10;
        }
    }

    return $respuestas;
}

/** Doce puntos: uno por encima del corte provisional. */
function vhiDoce(): array
{
    return array_combine(range(1, 10), ['2', '2', '1', '0', '0', '2', '2', '1', '0', '2']);
}

it('se diligencia y se cierra con sus cálculos, su sugerencia y sus remisiones', function () {
    $respuestas = respuestasVoz($this->examen);
    $cerrado = app(CerrarExamen::class)($this->examen, $respuestas, 0, [
        'diagnosticos' => [['cie11_id' => (string) $this->cie11->id, 'cie10_id' => (string) $this->cie10->id]],
        'vhi10' => vhiDoce(),
        'remisiones' => [$this->otorrino->id => ['marcada' => true, 'motivo' => ' Disfonía de tres meses '], $this->foniatria->id => ['marcada' => false, 'motivo' => 'No va']],
        'recomendaciones' => [(string) Recomendacion::where('codigo', 'voz_higiene')->sole()->id],
    ]);

    expect($cerrado->estado)->toBe(EstadoExamen::Cerrado)
        ->and($cerrado->fresh()->calculos['vhi10'])->toMatchArray(['total' => 12, 'respondidas' => 10, 'corte' => 11])
        ->and($cerrado->sugerencias()->sole()->only('regla', 'sugerido', 'elegido', 'parametros_simulados'))->toBe([
            'regla' => 'interpretacion_vhi10', 'sugerido' => 'por_encima_del_corte', 'elegido' => 'dentro_de_lo_esperado', 'parametros_simulados' => true,
        ])
        ->and($cerrado->respuestasVhi10()->count())->toBe(10)
        ->and($cerrado->remisiones()->get()->map->only('remision_id', 'motivo')->all())->toBe([['remision_id' => $this->otorrino->id, 'motivo' => 'Disfonía de tres meses']]);

    // Aunque el corte cambie después, la cerrada muestra lo que salió al cerrar.
    config(['clinico.vhi10.corte' => 30]);
    Livewire::test(VerHistoria::class, ['examen' => $cerrado])
        ->assertSee('Puntaje total')
        ->assertSee('La gente le oye con dificultad debido a su voz')
        ->assertSee('El sistema sugirió: Por encima del punto de corte')
        ->assertSee('Disfonía de tres meses')
        ->assertSee('Higiene vocal');

    expect(fn () => RespuestaVhi10::firstOrFail()->update(['puntaje' => 4]))->toThrow(LogicException::class)
        ->and(fn () => RemisionExamen::sole()->delete())->toThrow(LogicException::class);
});

it('para cerrar exige las 10 respuestas y el motivo de cada remisión; remitir no es obligatorio', function () {
    $cerrar = fn (array $widgets) => app(CerrarExamen::class)($this->examen, respuestasVoz($this->examen), $this->examen->fresh()->revision, [
        'diagnosticos' => [['cie11_id' => (string) $this->cie11->id, 'cie10_id' => (string) $this->cie10->id]], ...$widgets,
    ]);

    try {
        $cerrar(['vhi10' => [10 => ''] + vhiDoce(), 'remisiones' => [$this->otorrino->id => ['marcada' => true, 'motivo' => '  ']]]);
        $this->fail('Cerró incompleta.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe([
            'vhi10.10' => ['Falta responder la pregunta 10 del VHI-10.'],
            "remisiones.{$this->otorrino->id}" => ['Falta el motivo de la remisión a Otorrinolaringología.'],
        ]);
    }

    $cerrar(['vhi10' => vhiDoce()]);
    expect($this->examen->fresh()->estado)->toBe(EstadoExamen::Cerrado);
});

it('una remisión a «Otra» pide además a quién; en las demás ese dato no se guarda', function () {
    $otra = Remision::where('codigo', 'voz_otra')->sole();
    $cerrar = fn (array $remisiones) => app(CerrarExamen::class)($this->examen, respuestasVoz($this->examen), 0, [
        'diagnosticos' => [['cie11_id' => (string) $this->cie11->id, 'cie10_id' => (string) $this->cie10->id]], 'vhi10' => vhiDoce(), 'remisiones' => $remisiones,
    ]);

    expect(fn () => $cerrar([$otra->id => ['marcada' => true, 'destino' => ' ', 'motivo' => 'Temblor']]))
        ->toThrow(ValidationException::class, 'Falta escribir a quién remite en «Otra».');

    $cerrar([
        $otra->id => ['marcada' => true, 'destino' => ' Neurología ', 'motivo' => 'Temblor'],
        $this->otorrino->id => ['marcada' => true, 'destino' => 'No aplica', 'motivo' => 'Control'],
    ]);
    $this->otorrino->update(['nombre' => 'Nombre cambiado después']);

    expect($this->examen->remisiones()->get()->map(fn ($r) => $r->aQuien())->sort()->values()->all())->toBe(['Neurología', 'Otorrinolaringología']);
});

it('el borrador guarda lo válido, avisa lo demás y no escribe si nada cambió', function () {
    $guardar = fn (array $widgets) => app(GuardarBorrador::class)($this->examen, [], $this->examen->fresh()->revision, $widgets);
    $deTamiz = Remision::create(['codigo' => 'tamiz_otra', 'nombre' => 'De tamiz', 'tipo_examen_id' => OrdenFactory::tipoExamen('tamiz')->id]);

    $datos = ['vhi10' => [1 => '3', 2 => '7', 3 => '0'], 'remisiones' => [
        $this->otorrino->id => ['marcada' => true, 'motivo' => ''],
        $this->foniatria->id => ['marcada' => true, 'motivo' => str_repeat('a', 501)],
        $deTamiz->id => ['marcada' => true, 'motivo' => 'x'],
    ]];

    expect(array_keys($guardar($datos)['errores']))->toBe(['vhi10.2', "remisiones.{$this->foniatria->id}", 'remisiones'])
        ->and($this->examen->respuestasVhi10()->pluck('puntaje', 'item')->all())->toBe([1 => 3, 3 => 0])
        ->and($this->examen->remisiones()->count())->toBe(2)
        ->and($this->examen->fresh()->revision)->toBe(1);

    $guardar($datos);
    expect($this->examen->fresh()->revision)->toBe(1);

    $guardar(['vhi10' => [3 => '1'], 'remisiones' => []]);
    expect($this->examen->respuestasVhi10()->pluck('puntaje', 'item')->all())->toBe([3 => 1])
        ->and($this->examen->remisiones()->count())->toBe(0);
});

it('la pantalla recalcula, sugiere con las 10 respuestas y avisa si se elige otra', function () {
    $pantalla = Livewire::test(FormularioExamen::class, ['examen' => $this->examen])
        ->set('seccion', 'cuestionario')
        ->assertSee('Punto de corte de prueba')
        ->assertSee('Faltan 10 respuestas para sugerir.')
        ->assertDontSee('Sugerido');

    foreach (vhiDoce() as $item => $puntaje) {
        $pantalla->set("vhi10.{$item}", $puntaje);
    }

    $pantalla->assertSee('Por qué: 12 de 40 puntos; el corte es más de 11.')
        ->assertSee('El sistema sugiere a partir del VHI-10.')
        ->set('respuestas.interpretacion_vhi10', 'dentro_de_lo_esperado')
        ->assertSee('Eligió una opción distinta de la sugerida')
        ->call('aceptarSugerencias', 'cuestionario', 1)
        ->assertSet('respuestas.interpretacion_vhi10', 'por_encima_del_corte')
        ->assertDontSee('Eligió una opción distinta de la sugerida');

    expect($this->examen->respuestasVhi10()->sum('puntaje'))->toEqual(12);

    Livewire::test(FormularioExamen::class, ['examen' => $this->examen->fresh()])->assertSet('vhi10.1', '2');
});

it('todas las secciones se pintan y una remisión marcada se conserva aunque la desactiven', function () {
    app(GuardarBorrador::class)($this->examen, [], 0, ['remisiones' => [$this->otorrino->id => ['marcada' => true, 'motivo' => 'Control']]]);
    $this->otorrino->update(['activo' => false]);
    $this->foniatria->update(['activo' => false]);
    $pantalla = Livewire::test(FormularioExamen::class, ['examen' => $this->examen->fresh()]);

    foreach ([...array_keys($this->examen->plantilla->plantilla()->secciones), FormularioExamen::REVISAR] as $seccion) {
        $pantalla->call('irA', $seccion)->assertReturned(true)->assertHasNoErrors();
    }

    $pantalla->assertSee('Falta responder la pregunta 1 del VHI-10.')
        ->call('irA', 'remisiones')
        ->assertSee('(inactiva)')
        ->assertDontSee('Foniatría')
        ->assertSet("remisiones.{$this->otorrino->id}.motivo", 'Control');
});

it('se audita sin mostrar el contenido clínico y la base rechaza valores fuera de rango', function () {
    app(GuardarBorrador::class)($this->examen, [], 0, ['vhi10' => [1 => '3'], 'remisiones' => [$this->otorrino->id => ['marcada' => true, 'motivo' => 'Secreto']]]);
    $nuevo = fn (string $modelo) => json_decode(DB::table('auditoria')->where('auditable_type', $modelo)->value('new_values'), true);

    expect($nuevo(RespuestaVhi10::class)['puntaje'])->toBe(DatoReservado::TEXTO)
        ->and($nuevo(RemisionExamen::class)['motivo'])->toBe(DatoReservado::TEXTO)
        ->and(fn () => DB::transaction(fn () => DB::table('vhi10_respuestas')->insert(['examen_id' => $this->examen->id, 'item' => 2, 'dominio' => 'funcional', 'puntaje' => 5])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('vhi10_respuestas')->insert(['examen_id' => $this->examen->id, 'item' => 1, 'dominio' => 'funcional', 'puntaje' => 1])))->toThrow(QueryException::class);
});

it('el Super admin administra el catálogo de remisiones por tipo de examen', function () {
    $this->actingAs(User::factory()->create()->assignRole(Rol::SuperAdmin->value));

    Livewire::test(GestionCatalogos::class)
        ->call('elegir', 'remisiones')
        ->assertSee('Otorrinolaringología')
        ->call('nueva')
        ->set('codigo', 'voz_neurologia')
        ->set('nombre', 'Neurología')
        ->set('extras.tipo_examen_id', (string) $this->examen->tipo_examen_id)
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Remision::where('codigo', 'voz_neurologia')->exists())->toBeTrue();
});
