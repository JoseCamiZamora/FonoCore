<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Actions\Examenes\CancelarHistoria;
use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Actions\Examenes\IniciarExamen;
use App\Enums\EstadoExamen;
use App\Enums\Firmante;
use App\Enums\Rol;
use App\Enums\TipoTextoLegal;
use App\Livewire\Agenda\Agenda;
use App\Livewire\Examen\FormularioExamen;
use App\Livewire\Examen\VerHistoria;
use App\Models\Disponibilidad;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\NotaAclaratoria;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\TextoLegal;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TextosLegalesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, TextosLegalesSeeder::class]);
    $this->travelTo('2026-12-14 07:00:00'); // lunes

    $this->doctora = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->profesional->forceFill(['firma_ruta' => 'firmas/prueba.png', 'firma_sha256' => str_repeat('a', 64)])->save();
    Disponibilidad::factory()->for($this->profesional)->el('2026-12-14')->create();

    $this->paciente = Paciente::factory()->create(['primer_nombre' => 'Laura', 'primer_apellido' => 'Prueba', 'segundo_apellido' => null, 'direccion' => 'Calle Vieja 1']);
    $this->orden = Orden::factory()->for($this->paciente, 'paciente')->conTamiz()->create();
    $this->plantilla = PlantillaExamen::factory()->create();
    $this->completas = ['oido' => 'normal', 'horas' => 8];
});

function firmarConsentimiento(Orden $orden): void
{
    foreach (TipoTextoLegal::cases() as $tipo) {
        $orden->consentimientos()->create([
            'tipo' => $tipo, 'texto_legal_id' => TextoLegal::vigente($tipo)?->id, 'firmante' => Firmante::Paciente,
            'firmante_nombre' => 'Laura Prueba', 'firmante_documento' => '1', 'firma_ruta' => 'x.png',
            'firma_sha256' => str_repeat('b', 64), 'firmado_en' => now(), 'registrado_por' => User::factory()->create()->id,
        ]);
    }
}

/** Examen con cita hoy a las 8 y el consentimiento firmado. */
function examenAgendado(Orden $orden, Profesional $profesional): Examen
{
    firmarConsentimiento($orden);
    app(AgendarExamenes::class)($orden, $orden->examenes()->pluck('id')->all(), $profesional, CarbonImmutable::parse('2026-12-14 08:00'));

    return $orden->examenes()->sole();
}

function examenEnProceso(Orden $orden, Profesional $profesional): Examen
{
    return app(IniciarExamen::class)(examenAgendado($orden, $profesional), $profesional);
}

describe('abrir', function () {
    it('pasa a En proceso con la versión vigente de la plantilla', function () {
        $segunda = PlantillaExamen::factory()->create(['version' => 2]);
        $examen = examenEnProceso($this->orden, $this->profesional);

        expect($examen->fresh())
            ->estado->toBe(EstadoExamen::EnProceso)
            ->plantilla_id->toBe($segunda->id)
            ->respuestas->toBe([])
            ->iniciado_en->not->toBeNull();

        PlantillaExamen::factory()->create(['version' => 3]);
        expect($examen->fresh()->plantilla_id)->toBe($segunda->id)
            ->and(fn () => $examen->fresh()->forceFill(['plantilla_id' => $this->plantilla->id])->save())->toThrow(LogicException::class, 'plantilla');
    });

    it('no sin el consentimiento firmado', function () {
        app(AgendarExamenes::class)($this->orden, $this->orden->examenes()->pluck('id')->all(), $this->profesional, CarbonImmutable::parse('2026-12-14 08:00'));
        $cita = $this->orden->citas()->sole();
        $examen = $this->orden->examenes()->sole();

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->call('abrirHistoria', $cita->id, $examen->id)
            ->assertHasErrors('examen')
            ->assertSee('Falta firmar el consentimiento')
            ->assertNoRedirect();

        expect($examen->fresh()->estado)->toBe(EstadoExamen::Asignado);
    });

    it('no antes del día de la cita, sin cita, por otra profesional, dos veces ni sin plantilla', function () {
        $examen = examenAgendado($this->orden, $this->profesional);
        $abrir = fn (?Profesional $quien = null) => app(IniciarExamen::class)($examen, $quien ?? $this->profesional);

        $this->travelTo('2026-12-13 23:00:00');
        expect($abrir)->toThrow(ValidationException::class, 'se abre desde ese día');

        $this->travelTo('2026-12-14 06:00:00');
        $otra = Profesional::factory()->create();
        expect(fn () => $abrir($otra))->toThrow(ValidationException::class, 'ya no se puede abrir');

        DB::table('plantillas_examen')->update(['es_borrador' => true]);
        config(['clinico.permitir_plantilla_borrador' => false]);
        expect($abrir)->toThrow(ValidationException::class, 'plantilla publicada');

        config(['clinico.permitir_plantilla_borrador' => true]);
        $abrir();
        expect($abrir)->toThrow(ValidationException::class, 'ya no se puede abrir');

        $sinCita = Orden::factory()->conTamiz()->create();
        firmarConsentimiento($sinCita);
        expect(fn () => app(IniciarExamen::class)($sinCita->examenes()->sole(), $this->profesional))->toThrow(ValidationException::class);
    });

    it('se abre desde la agenda y después se continúa', function () {
        $examen = examenAgendado($this->orden, $this->profesional);
        $agenda = fn () => Livewire::actingAs($this->doctora)->test(Agenda::class)->set('citaId', $examen->cita_id);

        $agenda()->assertSee('Abrir historia')
            ->call('abrirHistoria', $examen->cita_id, $examen->id)
            ->assertRedirect(route('hc.diligenciar', $examen));

        $agenda()->assertDontSee('Abrir historia')->assertSee('Continuar');
    });

    it('el Registrador no ve los botones ni puede abrirla', function () {
        $examen = examenAgendado($this->orden, $this->profesional);
        $registrador = User::factory()->create()->assignRole(Rol::Registrador->value);

        Livewire::actingAs($registrador)->test(Agenda::class)
            ->set('citaId', $examen->cita_id)
            ->assertDontSee('Abrir historia')
            ->call('abrirHistoria', $examen->cita_id, $examen->id)
            ->assertForbidden();
    });
});

describe('guardar', function () {
    it('guarda lo válido aunque falten datos o haya errores, y los devuelve', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        $resultado = app(GuardarBorrador::class)($examen, ['oido' => 'normal', 'horas' => '50', 'trabajos' => [['estado' => 'raro', 'empresa' => 'Acme']], 'intruso' => 1], 0);

        expect($resultado['errores'])->toHaveKeys(['horas', 'trabajos.0.estado'])
            ->and($examen->fresh()->respuestas)->toBe(['oido' => 'normal', 'trabajos' => [['empresa' => 'Acme']]])
            ->and($examen->fresh()->revision)->toBe(1);
    });

    it('si nada cambió no escribe ni audita', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        $datos = ['horas' => '8', 'oido' => 'normal', 'riesgos' => ['vibracion', 'ruido']];
        app(GuardarBorrador::class)($examen, $datos, 0);
        $auditorias = $examen->audits()->count();

        app(GuardarBorrador::class)($examen, $datos, 1);

        expect($examen->fresh()->revision)->toBe(1)->and($examen->audits()->count())->toBe($auditorias);
    });

    it('no pisa lo que se guardó desde otra ventana', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        app(GuardarBorrador::class)($examen, ['horas' => 4], 0);

        expect(fn () => app(GuardarBorrador::class)($examen, ['horas' => 9], 0))->toThrow(ValidationException::class, 'otra ventana')
            ->and($examen->fresh()->respuestas)->toBe(['horas' => 4]);
    });

    it('la auditoría dice que cambió, no qué se escribió', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        app(GuardarBorrador::class)($examen, ['oido' => 'anormal', 'oido_cual' => 'Tapón de cera'], 0);

        $ultima = $examen->audits()->latest('id')->first();
        expect($ultima->new_values['respuestas'])->toBe(DatoReservado::TEXTO)
            ->and(DB::table('auditoria')->where('new_values', 'like', '%cera%')->exists())->toBeFalse();
    });
});

describe('cerrar', function () {
    it('exige los obligatorios que aplican', function (array $respuestas, array $faltan) {
        $examen = examenEnProceso($this->orden, $this->profesional);

        try {
            app(CerrarExamen::class)($examen, $respuestas, 0);
            $errores = [];
        } catch (ValidationException $e) {
            $errores = array_keys($e->errors());
        }

        expect($errores)->toBe($faltan)
            ->and($examen->fresh()->estado)->toBe($faltan === [] ? EstadoExamen::Cerrado : EstadoExamen::EnProceso);
    })->with([
        'nada' => [[], ['oido', 'horas']],
        'falta el condicional' => [['oido' => 'anormal', 'horas' => 1], ['oido_cual']],
        'fila a medias' => [['oido' => 'normal', 'horas' => 1, 'trabajos' => [['estado' => 'normal']]], ['trabajos.0.empresa']],
        'fuera de rango' => [['oido' => 'normal', 'horas' => 25], ['horas']],
        'completa, con cero horas' => [['oido' => 'normal', 'horas' => 0], []],
    ]);

    it('no sin la firma o el registro de la profesional', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        $this->profesional->forceFill(['firma_ruta' => null, 'firma_sha256' => null])->save();

        expect(fn () => app(CerrarExamen::class)($examen, $this->completas, 0))->toThrow(ValidationException::class, 'firma');
    });

    it('queda inmutable y conserva los datos del paciente como estaban', function () {
        $examen = app(CerrarExamen::class)(examenEnProceso($this->orden, $this->profesional), $this->completas + ['oido_cual' => 'ya no aplica'], 0);
        $this->paciente->update(['direccion' => 'Calle Nueva 2']);
        $cerrado = $examen->fresh();

        expect($cerrado->respuestas)->toEqual($this->completas)
            ->and($cerrado->cerrado_en)->not->toBeNull()
            ->and(fn () => $cerrado->forceFill(['respuestas' => []])->save())->toThrow(LogicException::class, 'cerrado')
            ->and(fn () => $cerrado->fresh()->delete())->toThrow(LogicException::class)
            ->and(fn () => app(GuardarBorrador::class)($examen, ['horas' => 1], 1))->toThrow(ValidationException::class, 'Cerrado')
            ->and(fn () => app(CerrarExamen::class)($examen, $this->completas, 1))->toThrow(ValidationException::class, 'Cerrado');

        Livewire::actingAs($this->doctora)->test(VerHistoria::class, ['examen' => $cerrado])
            ->assertSee('Calle Vieja 1')->assertDontSee('Calle Nueva 2');
    });

    it('la base rechaza una historia cerrada sin sus datos', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        expect(fn () => DB::table('examenes')->where('id', $examen->id)->update(['estado' => 'cerrado']))
            ->toThrow(QueryException::class, 'examenes_cerrado_completo_check');
    });
});

describe('cancelar una historia abierta', function () {
    it('exige el motivo, conserva lo escrito y es final', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        app(GuardarBorrador::class)($examen, ['horas' => 4], 0);

        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen->fresh()])
            ->set('motivoCancelacion', '   ')
            ->call('cancelarHistoria')
            ->assertHasErrors('motivoCancelacion')
            ->assertNoRedirect()
            ->set('motivoCancelacion', 'El trabajador se fue')
            ->call('cancelarHistoria')
            ->assertRedirect(route('agenda.index'));

        $cancelado = $examen->fresh();
        expect($cancelado)->estado->toBe(EstadoExamen::Cancelado)
            ->motivo_cancelacion->toBe('El trabajador se fue')
            ->respuestas->toBe(['horas' => 4])
            ->and($cancelado->audits()->latest('id')->first()->new_values['motivo_cancelacion'])->toBe(DatoReservado::TEXTO)
            ->and($this->doctora->can('diligenciar', $cancelado))->toBeFalse()
            ->and($this->doctora->can('anotar', $cancelado))->toBeFalse()
            ->and(fn () => app(GuardarBorrador::class)($cancelado, ['horas' => 5], 1))->toThrow(ValidationException::class, 'Cancelado')
            ->and(fn () => app(CancelarHistoria::class)($cancelado, 'Otra vez'))->toThrow(ValidationException::class, 'ya no se puede cancelar');

        $this->get(route('hc.ver', $cancelado))->assertOk()->assertSee('Historia cancelada')->assertSee('El trabajador se fue');
    });

    it('no una cerrada, ni por otra profesional', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        $pantalla = Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen]);
        $otra = User::factory()->create()->assignRole(Rol::Profesional->value);
        Profesional::factory()->for($otra, 'usuario')->create();

        $this->actingAs($otra);
        $pantalla->set('motivoCancelacion', 'Motivo')->call('cancelarHistoria')->assertForbidden();

        app(CerrarExamen::class)($examen, $this->completas, 0);
        expect(fn () => app(CancelarHistoria::class)($examen, 'Motivo'))->toThrow(ValidationException::class, 'Cerrado')
            ->and($examen->fresh()->estado)->toBe(EstadoExamen::Cerrado);
    });
});

describe('pantalla de la historia', function () {
    it('guarda al cambiar de sección, cuenta lo que falta y cierra', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        $pantalla = Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen])
            ->assertSet('seccion', 'primera')
            ->set('respuestas.oido', 'normal')
            ->call('irA', 'segunda')
            ->assertReturned(true)
            ->assertSet('seccion', 'segunda');

        expect($examen->fresh()->respuestas)->toBe(['oido' => 'normal']);

        $pantalla->call('irA', 'revisar')
            ->assertSee('Falta 1 dato para poder cerrar')
            ->assertSee('Falta responder: «Horas».')
            ->call('cerrar')
            ->assertReturned(false)
            ->assertHasErrors('respuestas.horas')
            ->set('respuestas.horas', '8')
            ->call('cerrar')
            ->assertReturned(true)
            ->assertRedirect(route('hc.ver', $examen));

        expect($examen->fresh()->estado)->toBe(EstadoExamen::Cerrado);
    });

    it('muestra el error junto al dato y guarda el resto', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen])
            ->set('seccion', 'segunda')
            ->set('respuestas.horas', '99')
            ->set('respuestas.ultima', '2025-01-31')
            ->call('guardar')
            ->assertReturned(true)
            ->assertHasErrors('respuestas.horas')
            ->assertSet('respuestas.horas', '99')
            ->assertSee('Guardado, salvo los datos con error');

        expect($examen->fresh()->respuestas)->toBe(['ultima' => '2025-01-31']);
    });

    it('guarda sin cerrar y se retoma otro día con lo que ya tenía', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen])
            ->set('respuestas.oido', 'normal')
            ->call('seguirDespues')
            ->assertReturned(true)
            ->assertRedirect(route('agenda.pendientes', ['pestana' => 'en_proceso']));

        expect($examen->fresh())->estado->toBe(EstadoExamen::EnProceso)->respuestas->toBe(['oido' => 'normal']);

        $this->travel(10)->days();
        $this->actingAs($this->doctora)->get(route('agenda.pendientes', ['pestana' => 'en_proceso']))
            ->assertOk()->assertSee('Continuar')->assertSee(route('hc.diligenciar', $examen));

        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen->fresh()])
            ->assertSet('respuestas.oido', 'normal')
            ->set('respuestas.horas', '8')
            ->call('cerrar')
            ->assertReturned(true);

        expect($examen->fresh()->estado)->toBe(EstadoExamen::Cerrado);
    });

    it('no sale si un dato no es válido, para no perderlo', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen])
            ->set('respuestas.horas', '99')
            ->call('seguirDespues')
            ->assertNoRedirect()
            ->assertHasErrors(['examen', 'respuestas.horas'])
            ->assertSee('Corríjalo para salir');
    });

    it('agrega y quita filas hasta el máximo', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen])
            ->set('seccion', 'segunda')
            ->call('agregarFila', 'trabajos')->call('agregarFila', 'trabajos')->call('agregarFila', 'trabajos')
            ->assertCount('respuestas.trabajos', 2)
            ->set('respuestas.trabajos.0.empresa', 'Uno')
            ->set('respuestas.trabajos.1.empresa', 'Dos')
            ->call('quitarFila', 'trabajos', 0)
            ->assertSet('respuestas.trabajos', [['empresa' => 'Dos']])
            ->call('agregarFila', 'horas')
            ->assertSet('respuestas.horas', null);

        expect($examen->fresh()->respuestas)->toBe(['trabajos' => [['empresa' => 'Dos']]]);
    });

    it('con dos ventanas, la segunda no pisa a la primera', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        $una = Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen]);
        $otra = Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $examen]);

        $una->set('respuestas.oido', 'normal')->call('guardar')->assertReturned(true);
        $otra->set('respuestas.oido', 'anormal')->call('irA', 'segunda')
            ->assertReturned(false)->assertSet('seccion', 'primera')->assertSee('otra ventana');

        app(CerrarExamen::class)($examen, $this->completas, 1);
        $una->call('guardar')->assertReturned(false)->assertSee('ya no se puede modificar');
    });

    it('solo la diligencia la profesional del examen; otra la ve sin poder cambiarla', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);
        $otra = User::factory()->create()->assignRole(Rol::Profesional->value);
        Profesional::factory()->for($otra, 'usuario')->create();

        $this->actingAs($otra)->get(route('hc.diligenciar', $examen))->assertRedirect(route('hc.ver', $examen));
        $this->get(route('hc.ver', $examen))->assertOk()->assertSee('Historia sin cerrar')->assertDontSee('Guardar ahora');
        expect($otra->can('diligenciar', $examen))->toBeFalse()->and($otra->can('verClinico', $examen))->toBeTrue();
    });

    it('nadie más la abre, ni con la dirección', function (Rol $rol) {
        $examen = examenEnProceso($this->orden, $this->profesional);
        $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : [])->assignRole($rol->value);

        $this->actingAs($usuario)->get(route('hc.ver', $examen))->assertForbidden();
        $this->get(route('hc.diligenciar', $examen))->assertForbidden();
    })->with([Rol::Registrador, Rol::SuperAdmin, Rol::Empresa]);

    it('una historia que no se ha abierto no existe', function () {
        $this->actingAs($this->doctora)->get(route('hc.ver', $this->orden->examenes()->sole()))->assertNotFound();
    });
});

describe('notas aclaratorias', function () {
    it('se agregan a una historia cerrada con autor, fecha y motivo, y no cambian', function () {
        $examen = app(CerrarExamen::class)(examenEnProceso($this->orden, $this->profesional), $this->completas, 0);

        Livewire::actingAs($this->doctora)->test(VerHistoria::class, ['examen' => $examen])
            ->call('agregarNota')
            ->assertHasErrors(['motivo', 'texto'])
            ->set('motivo', 'Error de digitación')->set('texto', 'Fueron 7 horas, no 8.')
            ->call('agregarNota')
            ->assertHasNoErrors()
            ->assertSee('Fueron 7 horas, no 8.')
            ->assertSet('texto', '');

        $nota = $examen->notas()->sole();
        expect($nota->usuario_id)->toBe($this->doctora->id)
            ->and($nota->audits()->sole()->new_values['texto'])->toBe(DatoReservado::TEXTO)
            ->and($examen->fresh()->respuestas)->toEqual($this->completas)
            ->and(fn () => $nota->update(['texto' => 'otro']))->toThrow(LogicException::class)
            ->and(fn () => $nota->fresh()->delete())->toThrow(LogicException::class);
    });

    it('no a una historia sin cerrar, ni de quien no atiende', function () {
        $examen = examenEnProceso($this->orden, $this->profesional);

        expect(fn () => app(AgregarNotaAclaratoria::class)($examen, $this->doctora, 'Motivo', 'Texto'))->toThrow(ValidationException::class, 'cerrada')
            ->and($this->doctora->can('anotar', $examen))->toBeFalse()
            ->and(NotaAclaratoria::count())->toBe(0);

        $cerrado = app(CerrarExamen::class)($examen, $this->completas, 0);
        expect($this->doctora->can('anotar', $cerrado))->toBeTrue()
            ->and(User::factory()->create()->assignRole(Rol::Registrador->value)->can('anotar', $cerrado))->toBeFalse();
    });
});

describe('antecedentes en Negativo', function () {
    beforeEach(function () {
        $lista = [['valor' => 'negativo', 'texto' => 'Negativo'], ['valor' => 'positivo', 'texto' => 'Positivo']];
        $campo = fn (string $clave, array $extra = []) => ['clave' => $clave, 'tipo' => 'opcion', 'etiqueta' => ucfirst($clave), 'obligatorio' => true, 'opciones' => $lista] + $extra;

        PlantillaExamen::factory()->create(['version' => 2, 'definicion' => ['clave' => 'tamiz', 'version' => 2, 'borrador' => false, 'secciones' => [
            ['clave' => 'antecedentes', 'titulo' => 'Antecedentes', 'bloques' => [
                ['titulo' => 'Personales', 'campos' => [$campo('rinitis'), $campo('diabetes')]],
                ['titulo' => 'Otológicos', 'campos' => [$campo('tinnitus'), ['clave' => 'notas', 'tipo' => 'texto', 'etiqueta' => 'Notas']]],
            ]],
            ['clave' => 'otra', 'titulo' => 'Otra', 'bloques' => [['titulo' => 'Otoscopia', 'campos' => [
                ['clave' => 'oido', 'tipo' => 'opcion', 'etiqueta' => 'Oído', 'obligatorio' => true, 'opciones' => [['valor' => 'normal', 'texto' => 'Normal'], ['valor' => 'anormal', 'texto' => 'Anormal']]],
            ]]]],
        ]]]);
        $this->examen = examenEnProceso($this->orden, $this->profesional);
    });

    it('marca solo los que faltan en la sección, sin tocar los positivos, y guarda', function () {
        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $this->examen])
            ->assertSee('Marcar los demás como Negativo')
            ->set('respuestas.diabetes', 'positivo')
            ->call('marcarNegativos', 'antecedentes')
            ->assertHasNoErrors()
            ->assertReturned(true);

        expect($this->examen->fresh()->respuestas)->toEqual(['rinitis' => 'negativo', 'diabetes' => 'positivo', 'tinnitus' => 'negativo']);
    });

    it('no aparece ni hace nada donde no hay antecedentes', function () {
        Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $this->examen])
            ->call('irA', 'otra')
            ->assertDontSee('Marcar los demás como Negativo')
            ->call('marcarNegativos', 'otra')
            ->call('marcarNegativos', 'inventada')
            ->assertOk();

        expect($this->examen->fresh()->respuestas)->toBe([]);
    });

    it('no cambia una historia que ya no está abierta', function () {
        $pantalla = Livewire::actingAs($this->doctora)->test(FormularioExamen::class, ['examen' => $this->examen]);
        app(CancelarHistoria::class)($this->examen->fresh(), 'Se abrió por error');

        $pantalla->call('marcarNegativos', 'antecedentes')->assertHasErrors('examen')->assertReturned(false);

        expect($this->examen->fresh()->respuestas ?? [])->toBe([]);
    });
});
