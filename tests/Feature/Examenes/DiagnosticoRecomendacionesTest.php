<?php

use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Actions\Ordenes\ActualizarDatosLaborales;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Admin\Catalogos\GestionCatalogos;
use App\Livewire\Admin\Equivalencias\GestionEquivalenciasCie;
use App\Livewire\Examen\FormularioExamen;
use App\Livewire\Examen\VerHistoria;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Models\Catalogos\Recomendacion;
use App\Models\Catalogos\TipoExamen;
use App\Models\Catalogos\Turno;
use App\Models\Diagnostico;
use App\Models\EquivalenciaCie;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use App\Support\Examenes\BuscadorCie;
use App\Support\Examenes\RecomendacionesHistoria;
use Database\Factories\OrdenFactory;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * HC-F3-04: diagnósticos con codificación dual, equivalencias CIE-10 → CIE-11 propias, recomendaciones y datos
 * laborales desde la historia.
 */

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00');

    $this->doctora = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->profesional->forceFill(['firma_ruta' => 'firmas/prueba.png', 'firma_sha256' => str_repeat('a', 64)])->save();
    $this->paciente = Paciente::factory()->create();
    $this->plantilla = PlantillaExamen::factory()->conDiagnostico()->create();

    $cie11 = fn (string $codigo, string $nombre) => Cie11::create(['codigo' => $codigo, 'nombre' => $nombre, 'uri' => "http://id.who.int/icd/{$codigo}", 'capitulo' => '10', 'es_hoja' => true, 'es_residual' => false]);
    $this->ruido11 = $cie11('AB37', 'Efectos del ruido en el oído interno');
    $this->cerumen11 = $cie11('AB13', 'Conducto auditivo obstruido por cerumen');
    $this->presbiacusia11 = $cie11('AB54', 'Presbiacusia');
    $cie11('AB54.0', 'Presbiacusia de inicio temprano');
    $this->ruido10 = Cie10::create(['codigo' => 'H833', 'nombre' => 'EFECTOS DEL RUIDO SOBRE EL OIDO INTERNO']);
    $this->presbiacusia10 = Cie10::create(['codigo' => 'H911', 'nombre' => 'PRESBIACUSIA']);

    $tamiz = OrdenFactory::tipoExamen('tamiz');
    $this->proteccion = Recomendacion::create(['codigo' => 'tamiz_proteccion', 'nombre' => 'Usar protección auditiva', 'tipo_examen_id' => $tamiz->id, 'orden' => 10]);
    $this->otorrino = Recomendacion::create(['codigo' => 'tamiz_otorrino', 'nombre' => 'Remisión a otorrinolaringología', 'tipo_examen_id' => $tamiz->id, 'orden' => 20]);
    $voz = TipoExamen::firstOrCreate(['codigo' => 'voz'], ['nombre' => 'Voz', 'especialidad' => 'Fonoaudiología']);
    $this->deVoz = Recomendacion::create(['codigo' => 'voz_reposo', 'nombre' => 'Reposo vocal', 'tipo_examen_id' => $voz->id]);
});

function historiaDiagnostico(Paciente $paciente, Profesional $profesional, PlantillaExamen $plantilla): Examen
{
    $examen = Orden::factory()->for($paciente, 'paciente')->conTamiz()->create()->examenes()->sole();
    $examen->forceFill([
        'estado' => EstadoExamen::EnProceso, 'profesional_id' => $profesional->id, 'plantilla_id' => $plantilla->id,
        'respuestas' => [], 'iniciado_en' => now(),
    ])->save();

    return $examen->fresh();
}

/** @param  array<string, mixed>  $datos */
function filaDiagnostico(array $datos = []): array
{
    return [...['cie11_id' => '', 'cie10_id' => '', 'tipo' => '', 'origen' => '', 'observaciones' => ''], ...array_map(fn ($v) => (string) $v, $datos)];
}

describe('buscador', function () {
    it('pone primero el código, luego la palabra completa y al final el fragmento, sin tildes', function () {
        expect(BuscadorCie::buscar(Cie11::class, 'ruido')->pluck('codigo')->all())->toBe(['AB37', 'AB13'])
            ->and(BuscadorCie::buscar(Cie11::class, 'oido interno')->pluck('codigo')->all())->toBe(['AB37'])
            ->and(BuscadorCie::buscar(Cie11::class, 'ab5')->pluck('codigo')->all())->toBe(['AB54', 'AB54.0'])
            ->and(BuscadorCie::buscar(Cie11::class, 'AB54.0')->pluck('codigo')->all())->toBe(['AB54.0'])
            ->and(BuscadorCie::buscar(Cie10::class, 'h83.3')->pluck('codigo')->all())->toBe(['H833'])
            ->and(BuscadorCie::buscar(Cie11::class, 'r'))->toHaveCount(0)
            ->and(BuscadorCie::buscar(Cie11::class, '%_'))->toHaveCount(0);

        Cie11::where('codigo', 'like', 'AB54%')->update(['activo' => false]);
        expect(BuscadorCie::buscar(Cie11::class, 'presbiacusia'))->toHaveCount(0);
    });
});

describe('borrador y cierre', function () {
    it('volver a guardar conserva las recomendaciones marcadas, y solo quita la que se desmarca', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        Recomendacion::create(['codigo' => 'tamiz_lavado', 'nombre' => 'Lavado de oído', 'tipo_examen_id' => $examen->tipo_examen_id, 'orden' => 30]);
        // La última primero, para que el id de la fila no coincida con el de la recomendación.
        $ids = Recomendacion::where('tipo_examen_id', $examen->tipo_examen_id)->orderByDesc('id')->limit(3)->pluck('id')->all();
        $guardar = fn (array $marcadas) => RecomendacionesHistoria::guardar($examen, $marcadas);
        $guardadas = fn () => $examen->recomendaciones()->orderByDesc('recomendacion_id')->pluck('recomendacion_id')->all();

        expect($ids)->toHaveCount(3)
            ->and($guardar($ids))->toBeTrue()
            ->and($guardar($ids))->toBeFalse()
            ->and($guardadas())->toBe($ids)
            ->and($guardar([$ids[0], $ids[2]]))->toBeTrue()
            ->and($guardadas())->toBe([$ids[0], $ids[2]]);
    });

    it('guarda los diagnósticos y las recomendaciones; lo que no vale no se guarda y se dice', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);

        ['examen' => $guardado, 'errores' => $errores] = app(GuardarBorrador::class)($examen, [], 0, [
            'diagnosticos' => [
                filaDiagnostico(['cie11_id' => $this->ruido11->id, 'cie10_id' => $this->ruido10->id, 'tipo' => 'confirmado_nuevo', 'origen' => 'laboral', 'observaciones' => ' Bilateral ']),
                filaDiagnostico(),
                filaDiagnostico(['cie11_id' => 999999, 'tipo' => 'inventado']),
            ],
            'recomendaciones' => [(string) $this->otorrino->id, (string) $this->deVoz->id],
        ]);

        expect($guardado->revision)->toBe(1)
            ->and(array_keys($errores))->toBe(['diagnosticos.2.cie11_id', 'diagnosticos.2.tipo', 'recomendaciones'])
            ->and($examen->diagnosticos()->get()->map->only('posicion', 'cie11_id', 'observaciones')->all())->toBe([
                ['posicion' => 1, 'cie11_id' => $this->ruido11->id, 'observaciones' => 'Bilateral'],
            ])
            ->and($examen->recomendaciones()->pluck('recomendacion_id')->all())->toBe([$this->otorrino->id]);
    });

    it('para cerrar exige la CIE-11 y, durante la transición, la CIE-10 de cada diagnóstico; las recomendaciones no', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        $cerrar = fn (array $filas) => app(CerrarExamen::class)($examen, [], $examen->fresh()->revision, ['diagnosticos' => $filas, 'recomendaciones' => []]);

        try {
            $cerrar([filaDiagnostico(['cie10_id' => $this->ruido10->id]), filaDiagnostico(['cie11_id' => $this->presbiacusia11->id])]);
            $this->fail('Cerró sin los códigos.');
        } catch (ValidationException $e) {
            expect($e->errors())->toBe([
                'diagnosticos.0.cie11_id' => ['Falta el código CIE-11 del diagnóstico principal.'],
                'diagnosticos.1.cie10_id' => ['Falta el código CIE-10 del diagnóstico 2.'],
            ]);
        }

        $cerrar([filaDiagnostico(['cie11_id' => $this->ruido11->id, 'cie10_id' => $this->ruido10->id])]);
        expect($examen->fresh()->estado)->toBe(EstadoExamen::Cerrado)
            ->and($examen->recomendaciones()->count())->toBe(0);
    });

    it('terminada la transición solo pide la CIE-11', function () {
        config(['clinico.cie10_hasta' => '2026-12-13']);
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);

        app(CerrarExamen::class)($examen, [], 0, ['diagnosticos' => [filaDiagnostico(['cie11_id' => $this->ruido11->id])]]);

        expect($examen->fresh()->estado)->toBe(EstadoExamen::Cerrado)
            ->and(Diagnostico::sole()->cie10_id)->toBeNull();
    });

    it('lo de una historia cerrada no cambia, y se audita sin mostrar el dato', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);
        app(CerrarExamen::class)($examen, [], 0, [
            'diagnosticos' => [filaDiagnostico(['cie11_id' => $this->ruido11->id, 'cie10_id' => $this->ruido10->id])],
            'recomendaciones' => [(string) $this->proteccion->id],
        ]);

        expect(fn () => Diagnostico::sole()->update(['cie11_id' => $this->presbiacusia11->id]))->toThrow(LogicException::class)
            ->and(fn () => $examen->recomendaciones()->sole()->delete())->toThrow(LogicException::class)
            ->and(json_decode(DB::table('auditoria')->where('auditable_type', Diagnostico::class)->value('new_values'), true)['cie11_id'])->toBe(DatoReservado::TEXTO);
    });

    it('la base admite un solo diagnóstico por posición y solo tipos y orígenes conocidos', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        $insertar = fn (array $datos) => DB::table('diagnosticos')->insert(['examen_id' => $examen->id, 'posicion' => 1, ...$datos]);

        $insertar(['cie11_id' => $this->ruido11->id]);
        expect(fn () => $insertar([]))->toThrow(QueryException::class)
            ->and(fn () => DB::table('diagnosticos')->insert(['examen_id' => $examen->id, 'posicion' => 2, 'origen' => 'raro']))->toThrow(QueryException::class);
    });
});

describe('equivalencias CIE-10 → CIE-11', function () {
    it('se aprenden al cerrar y la siguiente vez la CIE-11 se llena sola al elegir la CIE-10', function () {
        $primera = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        app(CerrarExamen::class)($primera, [], 0, ['diagnosticos' => [filaDiagnostico(['cie11_id' => $this->ruido11->id, 'cie10_id' => $this->ruido10->id])]]);

        expect(EquivalenciaCie::sole()->only('cie10_id', 'cie11_id', 'origen', 'usuario_id'))->toBe([
            'cie10_id' => $this->ruido10->id, 'cie11_id' => $this->ruido11->id, 'origen' => 'aprendida', 'usuario_id' => $this->doctora->id,
        ]);

        $segunda = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        Livewire::test(FormularioExamen::class, ['examen' => $segunda])
            ->set('seccion', 'diagnostico')
            ->set('busquedaCie.0.cie10', 'ruido')
            ->assertSee('H833')
            ->call('elegirCie', 0, 'cie10', $this->ruido10->id)
            ->assertReturned(true)
            ->assertSet('diagnosticos.0.cie11_id', (string) $this->ruido11->id)
            ->assertSee('Propuesta por la equivalencia de la CIE-10. Puede cambiarla.')
            ->assertSee('Efectos del ruido en el oído interno');

        expect($segunda->diagnosticos()->sole()->cie11_id)->toBe($this->ruido11->id);
    });

    it('no pisa una CIE-11 ya elegida, no cambia una equivalencia que ya existe y no propone las inactivas', function () {
        $equivalencia = (new EquivalenciaCie(['cie10_id' => $this->ruido10->id, 'cie11_id' => $this->ruido11->id]))->forceFill(['origen' => 'administrador']);
        $equivalencia->save();
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->call('elegirCie', 0, 'cie11', $this->presbiacusia11->id)
            ->call('elegirCie', 0, 'cie10', $this->ruido10->id)
            ->assertSet('diagnosticos.0.cie11_id', (string) $this->presbiacusia11->id);

        app(CerrarExamen::class)($examen, [], $examen->fresh()->revision, ['diagnosticos' => [filaDiagnostico(['cie11_id' => $this->presbiacusia11->id, 'cie10_id' => $this->ruido10->id])]]);
        expect($equivalencia->fresh()->cie11_id)->toBe($this->ruido11->id);

        $equivalencia->forceFill(['activo' => false])->save();
        expect(EquivalenciaCie::propuestaPara($this->ruido10->id))->toBeNull()
            ->and(fn () => $equivalencia->delete())->toThrow(LogicException::class);
    });

    it('el administrador las corrige y agrega; la CIE-10 no se repite', function () {
        $admin = User::factory()->create()->assignRole(Rol::SuperAdmin->value);
        (new EquivalenciaCie(['cie10_id' => $this->ruido10->id, 'cie11_id' => $this->ruido11->id]))->forceFill(['origen' => 'aprendida'])->save();
        $this->actingAs($admin);

        Livewire::test(GestionEquivalenciasCie::class)
            ->assertSee('H833')
            ->call('nueva')
            ->call('elegir', 'cie10', $this->ruido10->id)
            ->call('elegir', 'cie11', $this->presbiacusia11->id)
            ->call('guardar')
            ->assertHasErrors(['cie10_id'])
            ->call('nueva')
            ->set('buscarCie10', 'presbi')
            ->assertSee('H911')
            ->call('elegir', 'cie10', $this->presbiacusia10->id)
            ->call('elegir', 'cie11', $this->presbiacusia11->id)
            ->call('guardar')
            ->assertHasNoErrors();

        expect(EquivalenciaCie::where('cie10_id', $this->presbiacusia10->id)->sole()->only('cie11_id', 'origen', 'usuario_id'))
            ->toBe(['cie11_id' => $this->presbiacusia11->id, 'origen' => 'administrador', 'usuario_id' => $admin->id]);

        $this->actingAs($this->doctora)->get(route('admin.equivalencias-cie.index'))->assertForbidden();
    });
});

describe('recomendaciones', function () {
    it('la pantalla ofrece las del tipo de examen, activas, y conserva una marcada aunque la desactiven', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);
        app(GuardarBorrador::class)($examen, [], 0, ['diagnosticos' => [filaDiagnostico()], 'recomendaciones' => [(string) $this->otorrino->id]]);
        $this->otorrino->update(['activo' => false]);
        $this->proteccion->update(['activo' => false]);

        Livewire::test(FormularioExamen::class, ['examen' => $examen->fresh()])
            ->set('seccion', 'recomendaciones')
            ->assertSee('Remisión a otorrinolaringología')
            ->assertSee('(inactiva)')
            ->assertDontSee('Usar protección auditiva')
            ->assertDontSee('Reposo vocal')
            ->assertSet('recomendacionesElegidas', [(string) $this->otorrino->id]);
    });

    it('el catálogo se administra con su tipo de examen', function () {
        $this->actingAs(User::factory()->create()->assignRole(Rol::SuperAdmin->value));

        Livewire::test(GestionCatalogos::class)
            ->call('elegir', 'recomendaciones')
            ->call('nueva')
            ->set('codigo', 'tamiz_nueva')
            ->set('nombre', 'Nueva recomendación')
            ->set('extras.tipo_examen_id', (string) OrdenFactory::tipoExamen('tamiz')->id)
            ->call('guardar')
            ->assertHasNoErrors();

        expect(Recomendacion::where('codigo', 'tamiz_nueva')->sole()->tipo_examen_id)->toBe(OrdenFactory::tipoExamen('tamiz')->id);
    });
});

describe('datos laborales desde la historia', function () {
    it('se corrigen en la orden, quedan auditados y la historia cerrada no cambia', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        $otroTurno = Turno::firstOrCreate(['codigo' => 'nocturno_prueba'], ['nombre' => 'Nocturno de prueba']);
        $this->actingAs($this->doctora);

        Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->call('abrirDatosLaborales')
            ->assertSet('mostrarDatosLaborales', true)
            ->set('laborales.cargo', '')
            ->call('guardarDatosLaborales')
            ->assertHasErrors(['laborales.cargo'])
            ->set('laborales.cargo', '  Soldador   de planta ')
            ->set('laborales.turno_id', (string) $otroTurno->id)
            ->call('guardarDatosLaborales')
            ->assertHasNoErrors()
            ->assertSet('mostrarDatosLaborales', false)
            ->assertSee('Soldador de planta');

        $orden = $examen->orden->fresh();
        expect($orden->only('cargo', 'turno_id'))->toBe(['cargo' => 'Soldador de planta', 'turno_id' => $otroTurno->id])
            ->and(DB::table('auditoria')->where('auditable_type', Orden::class)->where('event', 'updated')->exists())->toBeTrue();
    });

    it('solo con una historia abierta de la orden', function () {
        $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
        app(CerrarExamen::class)($examen, [], 0, ['diagnosticos' => [filaDiagnostico(['cie11_id' => $this->ruido11->id, 'cie10_id' => $this->ruido10->id])]]);
        $orden = $examen->orden->fresh();

        expect(fn () => app(ActualizarDatosLaborales::class)($orden, ['cargo' => 'Otro'] + $orden->only('turno_id', 'rango_salarial_id', 'fuente_exposicion_id')))
            ->toThrow(ValidationException::class, 'Los datos laborales se corrigen desde una historia abierta');
    });
});

it('la historia cerrada muestra los diagnósticos y las recomendaciones', function () {
    $examen = historiaDiagnostico($this->paciente, $this->profesional, $this->plantilla);
    app(CerrarExamen::class)($examen, ['otras' => 'Control en un año'], 0, [
        'diagnosticos' => [filaDiagnostico(['cie11_id' => $this->ruido11->id, 'cie10_id' => $this->ruido10->id, 'origen' => 'laboral'])],
        'recomendaciones' => [(string) $this->proteccion->id],
    ]);
    $this->actingAs($this->doctora);

    Livewire::test(VerHistoria::class, ['examen' => $examen])
        ->assertSee('Diagnóstico principal')
        ->assertSee('AB37 · Efectos del ruido en el oído interno')
        ->assertSee('H833 · EFECTOS DEL RUIDO SOBRE EL OIDO INTERNO')
        ->assertSee('Laboral')
        ->assertSee('Usar protección auditiva')
        ->assertSee('Control en un año');
});
