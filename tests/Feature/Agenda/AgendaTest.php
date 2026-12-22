<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Agenda\CancelarCita;
use App\Actions\Agenda\CancelarExamenes;
use App\Actions\Agenda\MarcarNoSePresento;
use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Agenda\Agenda;
use App\Livewire\Agenda\AgendarCita;
use App\Livewire\Agenda\BuscadorOrdenes;
use App\Livewire\Agenda\Pendientes;
use App\Livewire\Registro\Ordenes\OrdenesPaciente;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00'); // lunes

    $this->doctora = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->registrador = User::factory()->create()->assignRole(Rol::Registrador->value);
    Disponibilidad::factory()->for($this->profesional)->el('2026-12-14')->create();
});

/** @param  array<string, mixed>  $orden */
function ordenDe(string $nombre, array $orden = []): Orden
{
    return Orden::factory()->for(Paciente::factory()->create(['primer_nombre' => $nombre, 'primer_apellido' => 'Prueba', 'segundo_apellido' => null]), 'paciente')
        ->conTamiz()->create($orden);
}

function ponerCita(Orden $orden, Profesional $profesional, string $cuando = '2026-12-14 08:00'): Cita
{
    return app(AgendarExamenes::class)($orden, $orden->examenes()->pluck('id')->all(), $profesional, CarbonImmutable::parse($cuando));
}

function ponerEstado(Orden $orden, EstadoExamen $estado): Orden
{
    // Directo en la base: aquí importa el estado final, no cómo se llegó.
    $cierre = $estado !== EstadoExamen::Cerrado ? [] : [
        'plantilla_id' => PlantillaExamen::first()->id ?? PlantillaExamen::factory()->create()->id,
        'profesional_id' => Profesional::firstOrFail()->id,
        'respuestas' => '{}', 'encabezado' => '[]', 'cerrado_en' => now(),
    ];
    $orden->examenes()->toBase()->update(['estado' => $estado->value] + $cierre);

    return $orden;
}

it('abre agenda, pendientes y buscador a quien ve la agenda', function (Rol $rol, int $estado) {
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : [])->assignRole($rol->value);
    ponerCita(ordenDe('Laura'), $this->profesional);

    foreach (['agenda.index', 'agenda.pendientes', 'agenda.ordenes'] as $ruta) {
        $this->actingAs($usuario)->get(route($ruta))->assertStatus($estado);
    }
})->with([
    'doctora' => [Rol::Profesional, 200],
    'registrador' => [Rol::Registrador, 200],
    'super admin' => [Rol::SuperAdmin, 403],
    'empresa' => [Rol::Empresa, 403],
]);

describe('no se presentó', function () {
    it('solo desde la hora de la cita; marca la cita y sus exámenes', function () {
        $cita = ponerCita(ordenDe('Laura'), $this->profesional);

        expect(fn () => app(MarcarNoSePresento::class)($cita))->toThrow(ValidationException::class, 'Todavía no es la hora');

        $this->travelTo('2026-12-14 08:00:00');
        app(MarcarNoSePresento::class)($cita);

        expect($cita->fresh()->estado)->toBe(EstadoCita::Incumplida)
            ->and($cita->examenes()->sole()->estado)->toBe(EstadoExamen::NoSePresento)
            ->and($cita->audits()->where('event', 'updated')->exists())->toBeTrue()
            ->and(fn () => app(MarcarNoSePresento::class)($cita))->toThrow(ValidationException::class, 'ya no se puede marcar');
    });

    it('no, si la atención ya empezó', function () {
        $cita = ponerCita($orden = ordenDe('Laura'), $this->profesional);
        $this->travelTo('2026-12-14 08:10:00');
        ponerEstado($orden, EstadoExamen::EnProceso);

        expect(fn () => app(MarcarNoSePresento::class)($cita))->toThrow(ValidationException::class);
    });

    it('la misma orden se vuelve a agendar y la falta queda en la agenda de ese día', function () {
        $cita = ponerCita($orden = ordenDe('Laura'), $this->profesional);
        $this->travelTo('2026-12-14 09:00:00');
        app(MarcarNoSePresento::class)($cita);

        $nueva = ponerCita($orden, $this->profesional, '2026-12-14 10:00');

        expect($orden->examenes()->sole()->estado)->toBe(EstadoExamen::Asignado)
            ->and($orden->examenes()->sole()->cita_id)->toBe($nueva->id)
            ->and($cita->fresh()->estado)->toBe(EstadoCita::Incumplida);

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->set('citaId', $cita->id)
            ->assertSee('Los exámenes se volvieron a agendar en otra cita.');
    });
});

describe('agenda', function () {
    it('la profesional no ve las citas de otra, ni cambiando la URL; el Registrador elige', function () {
        $otra = Profesional::factory()->create();
        Disponibilidad::factory()->for($otra)->el('2026-12-14')->create();
        ponerCita(ordenDe('Laura'), $this->profesional);
        $ajena = ponerCita(ordenDe('Carlos'), $otra);

        foreach (['noSePresento', 'abrirCancelar', 'abrir'] as $accion) {
            Livewire::withQueryParams(['profesional' => (string) $otra->id])->actingAs($this->doctora)->test(Agenda::class)
                ->assertSee('Laura Prueba')->assertDontSee('Carlos Prueba')
                ->call($accion, $ajena->id)->assertNotFound();
        }

        Livewire::withQueryParams([])->actingAs($this->registrador)->test(Agenda::class)
            ->set('profesionalId', (string) $otra->id)
            ->assertSee('Carlos Prueba')->assertDontSee('Laura Prueba');
    });

    it('cambia de día saltando el domingo y, en la semana, abre el día de la cita', function () {
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-19')->create();
        $cita = ponerCita(ordenDe('Laura'), $this->profesional, '2026-12-19 08:40');

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->assertSee('No hay citas este día.')
            ->call('cambiarVista', 'semana')
            ->assertSee('14 al 19 de diciembre de 2026')
            ->assertSee('Laura Prueba')
            ->call('abrir', $cita->id)
            ->assertSet('vista', 'dia')
            ->assertSee('sábado 19 de diciembre de 2026')
            ->call('siguiente')
            ->assertSee('lunes 21 de diciembre de 2026')
            ->call('anterior')
            ->assertSee('sábado 19 de diciembre de 2026');
    });

    it('marca que no se presentó y ofrece volver a agendar', function () {
        $cita = ponerCita($orden = ordenDe('Laura'), $this->profesional);

        Livewire::actingAs($this->doctora)->test(Agenda::class)->assertDontSeeHtml('noSePresento(');

        $this->travelTo('2026-12-14 08:15:00');

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->assertSeeHtml('noSePresento(')
            ->call('noSePresento', $cita->id)
            ->assertHasNoErrors()
            ->assertSee('Laura Prueba no se presentó.')
            ->assertSee('Volver a agendar');

        expect($orden->examenes()->sole()->estado)->toBe(EstadoExamen::NoSePresento);
    });

    it('cancela una cita y la saca de la agenda', function () {
        $cita = ponerCita(ordenDe('Laura'), $this->profesional);

        Livewire::actingAs($this->registrador)->test(Agenda::class)
            ->call('abrirCancelar', $cita->id)
            ->set('destino', 'aplazado')
            ->set('motivo', 'Avisó')
            ->call('cancelarCita')
            ->assertHasNoErrors()
            ->assertSet('mostrarCancelar', false)
            ->assertSee('Cita cancelada.')
            ->assertSee('No hay citas este día.');
    });

    it('avisa si la profesional no tiene sus datos', function () {
        Livewire::actingAs(User::factory()->create()->assignRole(Rol::Profesional->value))->test(Agenda::class)
            ->assertSee('faltan los datos profesionales');
    });
});

describe('pendientes', function () {
    it('reparte los exámenes por pestaña, sin cerrados, cancelados ni órdenes viejas', function () {
        ordenDe('Asignada');
        ponerEstado(ordenDe('Aplazada'), EstadoExamen::Aplazado);
        ponerEstado(ordenDe('Proceso'), EstadoExamen::EnProceso);
        ponerEstado(ordenDe('Incumplida'), EstadoExamen::NoSePresento);
        ponerEstado(ordenDe('Cerrada'), EstadoExamen::Cerrado);
        ponerEstado(ordenDe('Cancelada'), EstadoExamen::Cancelado);
        ordenDe('Limite', ['fecha' => '2026-06-17']);
        ordenDe('Vieja', ['fecha' => '2026-06-16']);

        $ver = fn (string $pestana) => Livewire::withQueryParams(['pestana' => $pestana])->actingAs($this->registrador)->test(Pendientes::class)
            ->instance()->examenes()->map(fn ($e) => $e->orden->paciente->primer_nombre)->all();

        // Los más antiguos van primero.
        expect($ver('asignados'))->toBe(['Limite', 'Asignada', 'Aplazada'])
            ->and($ver('en_proceso'))->toBe(['Proceso'])
            ->and($ver('incumplidos'))->toBe(['Incumplida'])
            ->and($ver('otra'))->toHaveCount(3);
    });

    it('filtra por trabajador, orden, convenio y cita, desde la URL', function () {
        $empresa = Empresa::factory()->create();
        $laura = ordenDe('Laura', ['empresa_convenio_id' => $empresa->id, 'empresa_usuaria_id' => $empresa->id]);
        ponerCita($pedro = ordenDe('Pedro'), $this->profesional);
        ponerCita(ordenDe('Nora'), $this->profesional, '2026-12-14 11:20');
        $this->travelTo('2026-12-14 09:00:00');

        $ver = fn (array $filtros) => Livewire::withQueryParams($filtros)->actingAs($this->registrador)->test(Pendientes::class)
            ->instance()->examenes()->map(fn ($e) => $e->orden->paciente->primer_nombre)->all();

        expect($ver(['q' => 'lau']))->toBe(['Laura'])
            ->and($ver(['q' => $pedro->numero]))->toBe(['Pedro'])
            ->and($ver(['convenio' => (string) $empresa->id]))->toBe(['Laura'])
            ->and($ver(['cita' => 'sin_cita']))->toBe(['Laura'])
            ->and($ver(['cita' => 'ya_paso']))->toBe(['Pedro'])
            ->and($ver(['cita' => 'proximas']))->toBe(['Nora'])
            ->and($ver(['examen' => (string) OrdenFactory::tipoExamen('voz')->id]))->toBe([]);

        Livewire::withQueryParams([])->actingAs($this->registrador)->test(Pendientes::class)
            ->assertSee('Ya pasó')
            ->assertSee('Asignados (3)')
            ->assertSeeHtml(route('pacientes.ordenes.agendar', ['paciente' => $laura->paciente, 'orden' => $laura]));
    });
});

describe('buscador', function () {
    beforeEach(function () {
        $this->convenio = Empresa::factory()->create();
        $this->usuaria = Empresa::factory()->inactiva()->create();
        $this->vieja = ponerEstado(ordenDe('Andrés', ['fecha' => '2024-02-01', 'empresa_convenio_id' => $this->convenio->id, 'empresa_usuaria_id' => $this->usuaria->id]), EstadoExamen::Cerrado);
        $this->vieja->examenes()->create(['tipo_examen_id' => OrdenFactory::tipoExamen('voz')->id, 'enfasis_id' => OrdenFactory::enfasis('sistema_fonatorio')->id]);
        $this->cancelada = ponerEstado(ordenDe('Lucía', ['fecha' => '2026-11-03', 'tipo_evaluacion_id' => OrdenFactory::tipoEvaluacion('egreso')->id]), EstadoExamen::Cancelado);
        $this->ver = fn (array $filtros) => Livewire::withQueryParams($filtros)->actingAs($this->doctora)->test(BuscadorOrdenes::class)
            ->instance()->ordenes()->map(fn (Orden $o) => $o->paciente->primer_nombre)->all();
    });

    it('encuentra también las cerradas, canceladas y viejas; las recientes van primero', function () {
        expect(($this->ver)([]))->toBe(['Lucía', 'Andrés']);
    });

    it('cada filtro de la URL reproduce la misma lista', function () {
        $voz = (string) OrdenFactory::tipoExamen('voz')->id;

        expect(($this->ver)(['q' => 'andres']))->toBe(['Andrés'])
            ->and(($this->ver)(['q' => $this->cancelada->paciente->numero_documento]))->toBe(['Lucía'])
            ->and(($this->ver)(['numero' => $this->vieja->numero]))->toBe(['Andrés'])
            ->and(($this->ver)(['numero' => 'abc']))->toBe([])
            ->and(($this->ver)(['convenio' => (string) $this->convenio->id]))->toBe(['Andrés'])
            ->and(($this->ver)(['usuaria' => (string) $this->usuaria->id]))->toBe(['Andrés'])
            ->and(($this->ver)(['evaluacion' => (string) $this->cancelada->tipo_evaluacion_id]))->toBe(['Lucía'])
            ->and(($this->ver)(['estado' => 'cancelado']))->toBe(['Lucía'])
            ->and(($this->ver)(['examen' => $voz]))->toBe(['Andrés'])
            ->and(($this->ver)(['examen' => $voz, 'estado' => 'cerrado']))->toBe([])
            ->and(($this->ver)(['desde' => '2026-01-01']))->toBe(['Lucía'])
            ->and(($this->ver)(['hasta' => '2024-02-01']))->toBe(['Andrés'])
            ->and(($this->ver)(['desde' => 'ayer', 'estado' => 'x']))->toHaveCount(2);
    });

    it('busca al enviar el formulario y limpia los filtros', function () {
        Livewire::withQueryParams([])->actingAs($this->registrador)->test(BuscadorOrdenes::class)
            ->assertSee('2 órdenes encontradas')
            ->set('trabajador', 'lucia')
            ->call('buscar')
            ->assertSee('1 orden encontrada')
            ->assertDontSee('Andrés Prueba')
            ->call('limpiar')
            ->assertSet('trabajador', '')
            ->assertSee('Andrés Prueba');
    });

    it('una cita cancelada sale de la agenda, pero su orden sigue en el buscador', function () {
        app(CancelarCita::class)(ponerCita(ordenDe('Marta'), $this->profesional), 'cancelado', 'Se retiró');

        Livewire::withQueryParams([])->actingAs($this->doctora)->test(Agenda::class)->assertDontSee('Marta Prueba');
        expect(($this->ver)(['q' => 'marta']))->toBe(['Marta']);
    });
});

describe('cancelar un examen sin cita vigente', function () {
    it('cancela los que esperan cita, con motivo reservado en la auditoría', function (?EstadoExamen $estado) {
        $orden = ordenDe('Laura');
        if ($estado !== null) {
            ponerEstado($orden, $estado);
        }

        app(CancelarExamenes::class)($orden, $orden->examenes()->pluck('id')->all(), ' Se creó por error ');

        $examen = $orden->examenes()->sole();
        $registro = $examen->audits()->where('event', 'updated')->sole();

        expect($examen->estado)->toBe(EstadoExamen::Cancelado)
            ->and($examen->motivo_cancelacion)->toBe('Se creó por error')
            ->and($registro->new_values['motivo_cancelacion'])->toBe(DatoReservado::TEXTO);
    })->with(['asignado' => [null], 'aplazado' => [EstadoExamen::Aplazado], 'no se presentó' => [EstadoExamen::NoSePresento]]);

    it('no cancela uno con cita, en proceso, cerrado, ajeno, sin elegir ni sin motivo', function () {
        $cancelar = fn (Orden $orden, array $ids, ?string $motivo = 'Motivo') => fn () => app(CancelarExamenes::class)($orden, $ids, $motivo);
        $ids = fn (Orden $orden) => $orden->examenes()->pluck('id')->all();
        ponerCita($conCita = ordenDe('Laura'), $this->profesional);
        $libre = ordenDe('Pedro');

        expect($cancelar($conCita, $ids($conCita)))->toThrow(ValidationException::class)
            ->and($cancelar($libre, $ids($conCita)))->toThrow(ValidationException::class)
            ->and($cancelar($libre, []))->toThrow(ValidationException::class, 'Elija al menos un examen')
            ->and($cancelar($libre, $ids($libre), '  '))->toThrow(ValidationException::class, 'Escriba el motivo');

        foreach ([EstadoExamen::EnProceso, EstadoExamen::Cerrado] as $estado) {
            $orden = ponerEstado(ordenDe('Otro'), $estado);
            expect($cancelar($orden, $ids($orden)))->toThrow(ValidationException::class);
        }

        expect(Examen::where('estado', EstadoExamen::Cancelado)->count())->toBe(0);
    });

    it('desde pendientes cancela solo el examen elegido y sale de la lista', function () {
        $orden = ordenDe('Laura');
        $voz = $orden->examenes()->create(['tipo_examen_id' => OrdenFactory::tipoExamen('voz')->id, 'enfasis_id' => OrdenFactory::enfasis('sistema_fonatorio')->id]);

        Livewire::withQueryParams([])->actingAs($this->registrador)->test(Pendientes::class)
            ->assertSee('Asignados (2)')
            ->call('abrirCancelarExamenes', $orden->id, $voz->id)
            ->assertSet('examenesPorCancelar', [$voz->id])
            ->call('cancelarExamenes')
            ->assertHasErrors('motivo')
            ->set('motivoExamenes', 'Solo pidieron Tamiz')
            ->call('cancelarExamenes')
            ->assertHasNoErrors()
            ->assertSet('mostrarCancelarExamenes', false)
            ->assertSee('Examen cancelado.')
            ->assertSee('Asignados (1)');

        expect($voz->fresh()->estado)->toBe(EstadoExamen::Cancelado);
    });

    it('desde las órdenes del paciente propone todos y después muestra el motivo', function () {
        $orden = ordenDe('Laura');
        $pantalla = fn () => Livewire::actingAs($this->doctora)->test(OrdenesPaciente::class, ['paciente' => $orden->paciente]);

        $pantalla()->call('abrirCancelarExamenes', $orden->id)
            ->assertSet('examenesPorCancelar', $orden->examenes()->pluck('id')->all())
            ->set('motivoExamenes', 'Se creó por error')
            ->call('cancelarExamenes')
            ->assertHasNoErrors()
            ->assertRedirect();

        $pantalla()->assertSee('cancelado: Se creó por error')->assertDontSee('Agendar');
        $pantalla()->call('abrirCancelarExamenes', ordenDe('Pedro')->id)->assertNotFound();
    });

    it('lo permite a quien gestiona la agenda', function (Rol $rol, bool $puede) {
        expect(User::factory()->create()->assignRole($rol->value)->can('cancelar', Examen::class))->toBe($puede);
    })->with([
        'registrador' => [Rol::Registrador, true],
        'doctora' => [Rol::Profesional, true],
        'super admin' => [Rol::SuperAdmin, false],
        'empresa' => [Rol::Empresa, false],
    ]);
});

describe('publicar horas desde la agenda', function () {
    $enlace = fn (string $fecha) => e(route('agenda.disponibilidad', ['semana' => $fecha]));

    it('en un día sin horas publicadas lleva a publicarlas con esa fecha', function () use ($enlace) {
        Livewire::withQueryParams(['semana' => '2026-12-17'])->actingAs($this->doctora)->test(Agenda::class)
            ->assertSee('No tiene horas publicadas este día.')
            ->assertSeeHtml($enlace('2026-12-17'));
    });

    it('sin nada publicado, hoy y esta semana proponen la fecha de hoy', function () use ($enlace) {
        Disponibilidad::query()->delete();
        $this->travelTo('2026-12-16 07:00:00');

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->assertSeeHtml($enlace('2026-12-16'))
            ->call('cambiarVista', 'semana')
            ->assertSee('No tiene más horas publicadas esta semana.')
            ->assertSeeHtml($enlace('2026-12-16'));
    });

    it('no lo ofrece si ya hay horas, si el día pasó o en la agenda de otra persona', function () {
        Livewire::actingAs($this->doctora)->test(Agenda::class)->assertSee('No hay citas este día.')->assertDontSee('Publicar horas');
        Livewire::withQueryParams(['semana' => '2026-12-11'])->actingAs($this->doctora)->test(Agenda::class)->assertDontSee('Publicar horas');
        Livewire::withQueryParams(['semana' => '2026-12-17'])->actingAs($this->registrador)->test(Agenda::class)->assertDontSee('Publicar horas');
    });
});

describe('horas libres en la agenda', function () {
    it('muestra juntas las citas y las horas libres, en orden, en el día y en la semana', function () {
        ponerCita(ordenDe('Laura'), $this->profesional, '2026-12-14 08:40');

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->assertSeeInOrder(['08:00', 'Libre', '08:40', 'Laura Prueba', '09:20', 'Libre'])
            ->assertDontSeeHtml("abrirHora('2026-12-14 08:40')")
            ->call('cambiarVista', 'semana')
            ->assertSeeHtml("abrirHora('2026-12-14 09:20')")
            ->assertSeeHtml(e(route('agenda.disponibilidad', ['semana' => '2026-12-15'])));
    });

    it('no ofrece las horas que ya pasaron ni las de una profesional inactiva', function () {
        $this->travelTo('2026-12-14 08:30:00');
        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->assertDontSeeHtml("abrirHora('2026-12-14 08:00')")
            ->assertSeeHtml("abrirHora('2026-12-14 08:40')");

        $this->profesional->forceFill(['activo' => false])->save();
        Livewire::actingAs($this->registrador)->test(Agenda::class)->assertDontSeeHtml('abrirHora(');
    });

    it('una hora libre lista solo las órdenes que esperan cita y las busca', function () {
        $laura = ordenDe('Laura');
        ordenDe('Carlos');
        ponerCita(ordenDe('Marta'), $this->profesional, '2026-12-14 08:00');
        ponerEstado(ordenDe('Pedro'), EstadoExamen::Cerrado);
        ordenDe('Vieja', ['fecha' => '2025-01-10']);

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->call('abrirHora', '2026-12-14 08:40')
            ->assertSet('mostrarAgendar', true)
            ->assertSee('Agendar el lunes 14 de diciembre, 08:40')
            ->assertSee('Laura Prueba')->assertSee('Carlos Prueba')
            ->assertDontSeeHtml('Elegir a Marta')->assertDontSee('Pedro Prueba')->assertDontSee('Vieja Prueba')
            ->set('buscarOrden', 'laura')
            ->assertDontSee('Carlos Prueba')
            ->assertSeeHtml(e(route('pacientes.ordenes.agendar', [
                'paciente' => $laura->paciente_id, 'orden' => $laura, 'profesional' => $this->profesional->id, 'hora' => '2026-12-14 08:40',
            ])));
    });

    it('una hora ocupada o inventada no abre la ventana', function (string $hora) {
        ponerCita(ordenDe('Laura'), $this->profesional, '2026-12-14 08:00');

        Livewire::actingAs($this->doctora)->test(Agenda::class)
            ->call('abrirHora', $hora)
            ->assertSet('mostrarAgendar', false)
            ->assertHasErrors('cita');
    })->with(['ocupada' => '2026-12-14 08:00', 'sin publicar' => '2026-12-15 08:00', 'fuera de los bloques' => '2026-12-14 08:15', 'no existe' => '2026-02-30 08:00', 'texto' => 'mañana']);

    it('agenda con la hora y la profesional ya puestas, y vuelve a la agenda', function () {
        $orden = ordenDe('Laura');

        Livewire::withQueryParams(['hora' => '2026-12-14 08:40', 'profesional' => $this->profesional->id])
            ->actingAs($this->registrador)->test(AgendarCita::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->assertSet('inicio', '2026-12-14 08:40')
            ->assertSee('Volver a la agenda')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('agenda.index', ['semana' => '2026-12-14', 'profesional' => $this->profesional->id]));

        expect(Cita::sole()->inicio->format('H:i'))->toBe('08:40');
    });

    it('si la hora se ocupó antes de llegar, lo dice y deja elegir otra', function () {
        ponerCita(ordenDe('Carlos'), $this->profesional, '2026-12-14 08:40');
        $orden = ordenDe('Laura');

        Livewire::withQueryParams(['hora' => '2026-12-14 08:40', 'profesional' => $this->profesional->id])
            ->actingAs($this->doctora)->test(AgendarCita::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->assertSet('inicio', '')
            ->assertHasErrors('inicio')
            ->assertSeeHtml("elegir('2026-12-14 09:20')");
    });

    it('la consulta de lo que espera cita es la misma regla de sePuedeAgendar', function () {
        ponerCita(ordenDe('ConCita'), $this->profesional, '2026-12-14 08:00');

        foreach (EstadoExamen::cases() as $estado) {
            ponerEstado(ordenDe($estado->name), $estado);
        }

        expect(Examen::porAgendar()->orderBy('id')->pluck('id')->all())
            ->toBe(Examen::orderBy('id')->get()->filter->sePuedeAgendar()->pluck('id')->values()->all())
            ->not->toBeEmpty();
    });
});

describe('acciones directas en Pendientes', function () {
    beforeEach(function () {
        $this->cita = ponerCita($this->orden = ordenDe('Laura'), $this->profesional);
        $this->examenId = $this->orden->examenes()->sole()->id;
        $this->abrir = "abrirHistoria({$this->cita->id}, {$this->examenId})";
        $this->cambiar = route('pacientes.ordenes.reprogramar', ['paciente' => $this->orden->paciente_id, 'orden' => $this->orden, 'cita' => $this->cita]);
    });

    it('la doctora abre la historia desde el día de la cita, y antes solo cambia la fecha', function () {
        $this->travelTo('2026-12-13 10:00:00');
        Livewire::actingAs($this->doctora)->test(Pendientes::class)
            ->assertDontSeeHtml($this->abrir)->assertDontSee('No se presentó')
            ->assertSeeHtml($this->cambiar);

        PlantillaExamen::factory()->create(['tipo_examen_id' => OrdenFactory::tipoExamen('tamiz')->id]);
        $this->travelTo('2026-12-14 07:30:00');
        Livewire::actingAs($this->doctora)->test(Pendientes::class)
            ->assertSeeHtml($this->abrir)
            ->call('abrirHistoria', $this->cita->id, $this->examenId)
            ->assertHasErrors('historia') // Sin la firma no se abre.
            ->assertHasNoErrors('examen')
            ->assertSee('Falta firmar el consentimiento');
    });

    it('marca que no se presentó y pasa a Incumplidos', function () {
        $this->travelTo('2026-12-14 09:00:00');

        Livewire::actingAs($this->registrador)->test(Pendientes::class)
            ->assertDontSeeHtml($this->abrir)
            ->call('noSePresento', $this->cita->id)
            ->assertHasNoErrors()
            ->assertSee('Asignados (0)')->assertSee('Incumplidos (1)');
    });

    it('una doctora no abre ni marca la cita de otra', function () {
        $this->travelTo('2026-12-14 09:00:00');
        $otra = User::factory()->create()->assignRole(Rol::Profesional->value);
        Profesional::factory()->for($otra, 'usuario')->create();
        $pantalla = fn () => Livewire::actingAs($otra)->test(Pendientes::class);

        $pantalla()->assertSee('Laura Prueba')->assertDontSeeHtml($this->abrir)->assertDontSeeHtml("noSePresento({$this->cita->id})");
        $pantalla()->call('noSePresento', $this->cita->id)->assertNotFound();
        $pantalla()->call('abrirHistoria', $this->cita->id, $this->examenId)->assertNotFound();
    });
});

it('el menú deja arriba lo diario y agrupa las consultas, abiertas solo en sus pantallas', function () {
    $this->actingAs($this->doctora);
    $abierto = fn (string $ruta) => preg_match('/<ui-disclosure[^>]*\sopen\b[^>]*>(?:(?!<\/ui-disclosure>).)*Exámenes cerrados/su', (string) $this->get(route($ruta))->assertOk()->getContent()) === 1;

    $this->get(route('inicio'))->assertSeeInOrder(['Agenda', 'Pacientes', 'Consultas', 'Pendientes', 'Buscar órdenes', 'Exámenes cerrados']);
    expect($abierto('inicio'))->toBeFalse()
        ->and($abierto('agenda.pendientes'))->toBeTrue()
        ->and($abierto('reportes.examenes-cerrados'))->toBeTrue();
});
