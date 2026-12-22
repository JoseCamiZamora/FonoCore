<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Agenda\AgendarCita;
use App\Livewire\Agenda\MiDisponibilidad;
use App\Livewire\Registro\Ordenes\OrdenesPaciente;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\Profesional;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00'); // lunes

    $this->doctora = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->registrador = User::factory()->create()->assignRole(Rol::Registrador->value);

    $this->orden = Orden::factory()->conTamiz()->create();
    $this->orden->examenes()->create(['tipo_examen_id' => OrdenFactory::tipoExamen('voz')->id, 'enfasis_id' => OrdenFactory::enfasis('sistema_fonatorio')->id]);
    $this->parametros = ['paciente' => $this->orden->paciente, 'orden' => $this->orden];
});

function publicarMartes(Profesional $profesional): Disponibilidad
{
    return Disponibilidad::factory()->for($profesional)->el('2026-12-15')->create();
}

function citaDeLaOrden(Orden $orden, Profesional $profesional, string $hora = '09:20'): Cita
{
    return app(AgendarExamenes::class)($orden, $orden->examenes()->pluck('id')->all(), $profesional, CarbonImmutable::parse("2026-12-15 {$hora}"));
}

describe('acceso', function () {
    it('abre cada pantalla según el permiso', function (Rol $rol, int $disponibilidad, int $agendar) {
        $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : [])->assignRole($rol->value);
        publicarMartes($this->profesional);
        $cita = citaDeLaOrden(Orden::factory()->for($this->orden->paciente, 'paciente')->conTamiz()->create(), $this->profesional);

        $this->actingAs($usuario);
        $this->get(route('agenda.disponibilidad'))->assertStatus($disponibilidad);
        $this->get(route('pacientes.ordenes.agendar', $this->parametros))->assertStatus($agendar);
        $this->get(route('pacientes.ordenes.reprogramar', ['paciente' => $this->orden->paciente, 'orden' => $cita->orden_id, 'cita' => $cita]))->assertStatus($agendar);
    })->with([
        'doctora' => [Rol::Profesional, 200, 200],
        'registrador' => [Rol::Registrador, 403, 200],
        'super admin' => [Rol::SuperAdmin, 403, 403],
        'empresa' => [Rol::Empresa, 403, 403],
    ]);

    it('no abre la orden de otro paciente ni la cita de otra orden', function () {
        publicarMartes($this->profesional);
        $cita = citaDeLaOrden($this->orden, $this->profesional);
        $otra = Orden::factory()->conTamiz()->create();

        $this->actingAs($this->registrador);
        $this->get(route('pacientes.ordenes.agendar', ['paciente' => $otra->paciente, 'orden' => $this->orden]))->assertNotFound();
        $this->get(route('pacientes.ordenes.reprogramar', ['paciente' => $otra->paciente, 'orden' => $otra, 'cita' => $cita]))->assertNotFound();
    });

    it('muestra «Mi disponibilidad» en el menú solo a la Doctora', function () {
        $this->actingAs($this->doctora)->get(route('inicio'))->assertSee(route('agenda.disponibilidad'));
        $this->actingAs($this->registrador)->get(route('inicio'))->assertDontSee(route('agenda.disponibilidad'));
    });
});

describe('mi disponibilidad', function () {
    it('dice cuántas citas caben, publica y muestra la semana del espacio', function () {
        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->assertSet('form.duracion', 40)
            ->assertSee('Caben 6 citas: 08:00, 08:40, 09:20, 10:00, 10:40, 11:20.')
            ->assertSee('14 al 19 de diciembre de 2026')
            ->set('form.fecha', '2026-12-22')
            ->set('form.hasta', '09:20')
            ->assertSee('Caben 2 citas: 08:00, 08:40.')
            ->call('publicar')
            ->assertHasNoErrors()
            ->assertSee('Espacio publicado.')
            ->assertSet('semana', '2026-12-21')
            ->assertSee('08:00 – 09:20');

        expect(Disponibilidad::sole()->profesional_id)->toBe($this->profesional->id);
    });

    it('muestra los errores en cada campo', function () {
        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->set('form.fecha', '')
            ->set('form.repite', true)
            ->set('form.dias', [])
            ->call('publicar')
            ->assertHasErrors(['form.fecha', 'form.repetir_hasta', 'form.dias']);
    });

    it('propone la fecha con que se abre, y nunca una que ya pasó ni un domingo', function (string $semana, string $propuesta) {
        Livewire::withQueryParams(['semana' => $semana])->actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->assertSet('form.fecha', $propuesta);
    })->with([
        'sin fecha: hoy' => ['', '2026-12-14'],
        'el día elegido' => ['2026-12-24', '2026-12-24'],
        'ya pasó: hoy' => ['2026-12-01', '2026-12-14'],
        'domingo: el lunes' => ['2026-12-20', '2026-12-21'],
        'inválida: hoy' => ['x', '2026-12-14'],
    ]);

    it('al repetir dice cuántos días publica y los publica todos', function () {
        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->set('form.repite', true)
            ->set('form.repetir_hasta', '2026-12-21')
            ->assertSee('Se publican 7 días, del lunes 14 de diciembre al lunes 21 de diciembre.')
            ->call('publicar')
            ->assertHasNoErrors()
            ->assertSee('Se publicaron 7 espacios, del 14/12/2026 al 21/12/2026.');

        expect(Disponibilidad::count())->toBe(7);
    });

    it('antes de publicar dice qué festivos y qué días con horas se saltan', function () {
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-31')->create();

        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->set('form.fecha', '2026-12-24')
            ->assertDontSee('Publicar también los festivos')
            ->set('form.repite', true)
            ->set('form.repetir_hasta', '2027-01-02')
            ->assertSee('Publicar también los festivos')
            ->assertSee('viernes 25 de diciembre (Navidad), viernes 1 de enero (Año Nuevo)')
            ->assertSee('Se publican 6 días, del jueves 24 de diciembre al sábado 2 de enero. Se saltan los que ya tienen horas que se cruzan: 31/12/2026.')
            ->set('form.incluir_festivos', true)
            ->assertSee('Se publican 8 días')
            ->set('form.incluir_festivos', false)
            ->call('publicar')
            ->assertHasNoErrors()
            ->assertSee('Se publicaron 6 espacios, del 24/12/2026 al 02/01/2027. Se saltaron los días que ya tenían horas: 31/12/2026.');

        expect(Disponibilidad::count())->toBe(7);
    });

    it('avisa si la fecha de un solo espacio es festivo', function () {
        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->set('form.fecha', '2026-12-25')
            ->assertSee('Ojo: el viernes 25 de diciembre es festivo (Navidad).');
    });

    it('muestra solo sus citas, con el trabajador y los exámenes', function () {
        publicarMartes($this->profesional);
        citaDeLaOrden($this->orden, $this->profesional);
        $otra = Profesional::factory()->create();
        publicarMartes($otra);
        citaDeLaOrden($ajena = Orden::factory()->conTamiz()->create(), $otra);

        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->assertSee($this->orden->paciente->nombre_completo)
            ->assertSee('Tamiz y Voz')
            ->assertDontSee($ajena->paciente->nombre_completo);
    });

    it('edita y quita un espacio, pero no si deja una cita por fuera', function () {
        $espacio = publicarMartes($this->profesional);
        $cita = citaDeLaOrden($this->orden, $this->profesional);

        $pantalla = Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->call('editar', $espacio->id)
            ->assertSet('edicion.desde', '08:00')
            ->set('edicion.desde', '10:00')
            ->call('actualizar')
            ->assertHasErrors('edicion.desde')
            ->call('quitar')
            ->assertHasErrors('disponibilidad')
            ->set('edicion.desde', '09:00')
            ->call('actualizar')
            ->assertHasNoErrors()
            ->assertSet('mostrarEdicion', false);

        $cita->forceFill(['estado' => EstadoCita::Cancelada, 'motivo_cancelacion' => 'x'])->save();
        $pantalla->call('editar', $espacio->id)->call('quitar')->assertHasNoErrors();

        expect(Disponibilidad::count())->toBe(0);
    });

    it('no deja editar el espacio de otra profesional', function () {
        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->call('editar', publicarMartes(Profesional::factory()->create())->id)
            ->assertForbidden();
    });

    it('explica qué falta si no tiene datos profesionales', function () {
        $sinDatos = User::factory()->create()->assignRole(Rol::Profesional->value);

        Livewire::actingAs($sinDatos)->test(MiDisponibilidad::class)
            ->assertSee('Faltan sus datos profesionales')
            ->call('publicar')
            ->assertForbidden();
    });

    it('no se rompe con una semana inválida en la URL', function () {
        Livewire::withQueryParams(['semana' => 'x'])->actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->assertSee('14 al 19 de diciembre de 2026')
            ->call('semanaSiguiente')
            ->assertSet('semana', '2026-12-21');
    });

    it('el domingo abre la semana que viene, no la que ya pasó', function () {
        $this->travelTo('2026-12-20 10:00:00'); // domingo: no se atiende

        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->assertSee('21 al 26 de diciembre de 2026')
            ->call('irAHoy')
            ->assertSet('semana', '2026-12-21')
            ->call('semanaAnterior')
            ->assertSet('semana', '2026-12-14');

        Livewire::actingAs($this->registrador)->test(AgendarCita::class, $this->parametros)
            ->assertSee('21 al 26 de diciembre de 2026');
    });

    it('el sábado todavía muestra su propia semana', function () {
        $this->travelTo('2026-12-19 10:00:00'); // sábado: último día de atención

        Livewire::actingAs($this->doctora)->test(MiDisponibilidad::class)
            ->assertSee('14 al 19 de diciembre de 2026');
    });
});

describe('agendar', function () {
    it('propone los dos exámenes y la única profesional, y agenda la hora elegida', function () {
        publicarMartes($this->profesional);

        Livewire::actingAs($this->registrador)->test(AgendarCita::class, $this->parametros)
            ->assertSet('examenes', $this->orden->examenes()->orderBy('id')->pluck('id')->all())
            ->assertSet('profesionalId', $this->profesional->id)
            ->call('elegir', '2026-12-15 09:20')
            ->assertSee('Tamiz y Voz · martes 15 de diciembre, 09:20')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('pacientes.editar', ['paciente' => $this->orden->paciente, 'seccion' => 'ordenes']));

        expect(session('estado'))->toBe('Cita agendada: martes 15 de diciembre de 2026, 09:20, con Ana Torres.')
            ->and(Cita::sole()->examenes)->toHaveCount(2);
    });

    it('si la hora se ocupa mientras tanto, avisa y la quita de la lista', function () {
        publicarMartes($this->profesional);
        $pantalla = Livewire::actingAs($this->registrador)->test(AgendarCita::class, $this->parametros)->call('elegir', '2026-12-15 09:20');

        citaDeLaOrden(Orden::factory()->conTamiz()->create(), $this->profesional);

        $pantalla->call('guardar')
            ->assertHasErrors('inicio')
            ->assertSet('inicio', '')
            ->assertSee('Esa hora ya no está libre')
            ->assertDontSeeHtml("elegir('2026-12-15 09:20')")
            ->assertSeeHtml("elegir('2026-12-15 10:00')");
    });

    it('pide la hora y la profesional', function () {
        Profesional::factory()->create();

        Livewire::actingAs($this->registrador)->test(AgendarCita::class, $this->parametros)
            ->assertSet('profesionalId', null)
            ->assertSee('Elija la profesional para ver sus horas libres.')
            ->call('guardar')
            ->assertHasErrors('profesional')
            ->set('profesionalId', (string) $this->profesional->id)
            ->set('inicio', 'mañana')
            ->call('guardar')
            ->assertHasErrors('inicio');
    });

    it('a la Doctora le propone su propia agenda', function () {
        Profesional::factory()->create();

        Livewire::actingAs($this->doctora)->test(AgendarCita::class, $this->parametros)->assertSet('profesionalId', $this->profesional->id);
    });

    it('sin horas libres, la Doctora abre su agenda, publica y vuelve a la misma orden', function () {
        Livewire::actingAs($this->doctora)->test(AgendarCita::class, $this->parametros)
            ->assertSee('Abrir agenda')
            ->assertDontSee('pídale a la profesional')
            ->assertSeeHtml(e(route('agenda.disponibilidad', ['semana' => '2026-12-14', 'orden' => $this->orden->id])));

        Livewire::actingAs($this->doctora)->withQueryParams(['orden' => $this->orden->id])->test(MiDisponibilidad::class)
            ->assertSee('Volver a agendar la cita')
            ->set('form.fecha', '2026-12-22')
            ->call('publicar')
            ->assertHasNoErrors()
            ->assertSeeHtml(e(route('pacientes.ordenes.agendar', $this->parametros + ['semana' => '2026-12-21'])));
    });

    it('no ofrece volver sin una orden por agendar', function (string $orden) {
        Livewire::actingAs($this->doctora)->withQueryParams(['orden' => $orden])->test(MiDisponibilidad::class)
            ->assertOk()->assertDontSee('Volver a agendar la cita');
    })->with(['vacía' => '', 'inexistente' => '999999', 'inválida' => 'abc', 'enorme' => str_repeat('9', 30)]);

    it('no ofrece abrir la agenda de otra persona', function () {
        $otra = Profesional::factory()->create();

        Livewire::actingAs($this->doctora)->test(AgendarCita::class, $this->parametros)
            ->set('profesionalId', $otra->id)
            ->assertDontSee('Abrir agenda')->assertSee('pídale a la profesional');

        Livewire::actingAs($this->registrador)->test(AgendarCita::class, $this->parametros)
            ->set('profesionalId', $this->profesional->id)
            ->assertDontSee('Abrir agenda')->assertSee('pídale a la profesional');
    });

    it('cambia la hora de una cita', function () {
        publicarMartes($this->profesional);
        $cita = citaDeLaOrden($this->orden, $this->profesional);

        Livewire::actingAs($this->registrador)->test(AgendarCita::class, $this->parametros + ['cita' => $cita])
            ->assertSee('Cambiar la hora de la cita')
            ->call('elegir', '2026-12-15 11:20')
            ->call('guardar')
            ->assertHasNoErrors();

        expect($cita->fresh()->inicio->format('H:i'))->toBe('11:20')
            ->and(Cita::count())->toBe(1);
    });

    it('vuelve a la ficha si no hay nada por agendar', function () {
        publicarMartes($this->profesional);
        citaDeLaOrden($this->orden, $this->profesional);

        Livewire::actingAs($this->registrador)->test(AgendarCita::class, $this->parametros)
            ->assertRedirect(route('pacientes.editar', ['paciente' => $this->orden->paciente, 'seccion' => 'ordenes']));
    });
});

describe('órdenes del paciente', function () {
    it('muestra Agendar sin cita y, con ella, la hora y sus acciones', function () {
        $agendar = 'href="'.route('pacientes.ordenes.agendar', $this->parametros).'"';

        Livewire::actingAs($this->registrador)->test(OrdenesPaciente::class, ['paciente' => $this->orden->paciente])
            ->assertSee('Sin cita')->assertSeeHtml($agendar);

        publicarMartes($this->profesional);
        citaDeLaOrden($this->orden, $this->profesional);

        Livewire::actingAs($this->registrador)->test(OrdenesPaciente::class, ['paciente' => $this->orden->paciente])
            ->assertSee('15/12/2026 · 09:20')->assertSee('Ana Torres')->assertSee('Cambiar hora')
            ->assertDontSeeHtml($agendar);
    });

    it('cancela la cita con motivo y deja los exámenes aplazados', function () {
        publicarMartes($this->profesional);
        $cita = citaDeLaOrden($this->orden, $this->profesional);

        Livewire::actingAs($this->registrador)->test(OrdenesPaciente::class, ['paciente' => $this->orden->paciente])
            ->call('abrirCancelar', $cita->id)
            ->assertSee('¿Qué pasa con los exámenes?')
            ->call('cancelarCita')
            ->assertHasErrors(['destino', 'motivo'])
            ->set('destino', 'aplazado')
            ->set('motivo', 'Avisó que no puede venir')
            ->call('cancelarCita')
            ->assertHasNoErrors()
            ->assertRedirect();

        expect($this->orden->examenes()->get()->every(fn ($e) => $e->estado === EstadoExamen::Aplazado))->toBeTrue();
    });

    it('no cancela la cita de otro paciente', function () {
        publicarMartes($this->profesional);
        $ajena = citaDeLaOrden(Orden::factory()->conTamiz()->create(), $this->profesional);

        Livewire::actingAs($this->registrador)->test(OrdenesPaciente::class, ['paciente' => $this->orden->paciente])
            ->call('abrirCancelar', $ajena->id)
            ->assertNotFound();
    });
});
