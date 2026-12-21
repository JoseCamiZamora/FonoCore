<?php

use App\Enums\Rol;
use App\Livewire\Registro\Ordenes\FormularioOrden;
use App\Livewire\Registro\Ordenes\OrdenesPaciente;
use App\Livewire\Registro\Pacientes\FormularioPaciente;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\Turno;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    CarbonImmutable::setTestNow('2026-12-11 10:00:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function usuarioDeOrdenesEnPantalla(Rol $rol = Rol::Registrador): User
{
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : []);

    return $usuario->assignRole($rol->value);
}

function llenarOrden(Testable $prueba): Testable
{
    return $prueba
        ->set('form.examenes', [(string) OrdenFactory::tipoExamen('tamiz')->id, (string) OrdenFactory::tipoExamen('voz')->id])
        ->set('form.tipo_evaluacion_id', TipoEvaluacion::where('codigo', 'periodico')->value('id'))
        ->set('form.cargo', 'Operario de montacargas')
        ->set('form.turno_id', Turno::where('codigo', 'rotativo')->value('id'))
        ->set('form.rango_salarial_id', RangoSalarial::where('codigo', '1_a_2')->value('id'))
        ->set('form.fuente_exposicion_id', FuenteExposicion::where('codigo', 'empresa')->value('id'));
}

describe('acceso', function () {
    it('abre la pantalla de nueva orden solo con ordenes.gestionar', function (Rol $rol, int $estado) {
        $this->actingAs(usuarioDeOrdenesEnPantalla($rol))
            ->get(route('pacientes.ordenes.crear', Paciente::factory()->create()))
            ->assertStatus($estado);
    })->with([
        'registrador' => [Rol::Registrador, 200],
        'doctora sin el permiso' => [Rol::Profesional, 403],
        'super admin' => [Rol::SuperAdmin, 403],
        'empresa' => [Rol::Empresa, 403],
    ]);

    it('devuelve a la ficha si el registro del paciente está incompleto', function () {
        $paciente = Paciente::factory()->create();
        $paciente->forceFill(['registro_completo' => false, 'foto_ruta' => null])->save();

        Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioOrden::class, ['paciente' => $paciente])
            ->assertRedirect(route('pacientes.editar', $paciente));

        expect(session('aviso'))->toContain('incompleto');
    });
});

describe('formulario', function () {
    it('propone la convenio desde la empresa actual y crea la orden', function () {
        $empresa = Empresa::factory()->create();
        $paciente = Paciente::factory()->deEmpresa($empresa)->create();

        $prueba = Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioOrden::class, ['paciente' => $paciente])
            ->assertSet('form.empresa_convenio_id', $empresa->id)
            ->assertSet('form.fecha', '2026-12-11')
            ->assertSet('form.tipo_evaluacion_id', null)
            ->assertSee('Audiometría Ocupacional Tamiz')
            ->assertSee('Énfasis: Sistema Auditivo');

        llenarOrden($prueba)->call('guardar')
            ->assertHasNoErrors();

        $orden = Orden::sole();

        // Después de crear la orden se abre la firma del consentimiento (HC-F1-06).
        $prueba->assertRedirect(route('pacientes.ordenes.consentimiento', ['paciente' => $paciente, 'orden' => $orden]));

        expect($orden->empresa_convenio_id)->toBe($empresa->id)
            ->and($orden->empresa_usuaria_id)->toBe($empresa->id)
            ->and($orden->examenes)->toHaveCount(2)
            ->and(session('estado'))->toBe("Orden {$orden->numero} creada con 2 exámenes. Falta el consentimiento.");
    });

    it('muestra los errores bajo cada campo', function () {
        Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioOrden::class, ['paciente' => Paciente::factory()->deEmpresa()->create()])
            ->set('form.empresa_convenio_id', null)
            ->call('guardar')
            ->assertHasErrors(['form.examenes', 'form.cargo', 'form.turno_id', 'form.empresa_convenio_id']);

        expect(Orden::count())->toBe(0);
    });

    it('a un independiente no le pide empresa', function () {
        Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioOrden::class, ['paciente' => Paciente::factory()->create()])
            ->assertSee('no lleva empresa convenio ni usuaria')
            ->assertDontSee('Empresa convenio (pide y paga el examen)');
    });

    it('pide el acompañante a un menor de edad, calculado con la fecha de la orden', function () {
        $menor = Paciente::factory()->create(['fecha_nacimiento' => '2009-01-15']);

        $prueba = Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioOrden::class, ['paciente' => $menor])
            ->assertSee('menor de edad')
            ->assertSee('17 años a la fecha de la orden');

        llenarOrden($prueba)->call('guardar')->assertHasErrors(['form.acompanante_nombre', 'form.acompanante_telefono']);

        $prueba->set('form.acompanante_nombre', 'Rosa Ríos')
            ->set('form.acompanante_documento', '52123456')
            ->set('form.acompanante_parentesco', 'Madre')
            ->set('form.acompanante_telefono', '3105551234')
            ->call('guardar')
            ->assertHasNoErrors();

        expect(Orden::sole()->requiere_acompanante)->toBeTrue();
    });

    it('a un adulto le muestra los datos del acompañante solo si se marca', function () {
        Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioOrden::class, ['paciente' => Paciente::factory()->create(['fecha_nacimiento' => '1950-01-01'])])
            ->assertDontSee('menor de edad')
            ->assertDontSee('Parentesco')
            ->set('form.requiere_acompanante', true)
            ->assertSee('Parentesco')
            ->assertSee('El responsable es otra persona');
    });

    it('no ofrece exámenes sin énfasis configurado', function () {
        OrdenFactory::tipoExamen('otoemisiones');

        Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioOrden::class, ['paciente' => Paciente::factory()->create()])
            ->assertDontSee('Otoemisiones');
    });
});

describe('ficha del paciente', function () {
    it('lista las órdenes con el estado de cada examen', function () {
        $paciente = Paciente::factory()->create();
        $orden = Orden::factory()->conTamiz()->create(['paciente_id' => $paciente->id]);

        Livewire::actingAs(usuarioDeOrdenesEnPantalla(Rol::Profesional))
            ->test(OrdenesPaciente::class, ['paciente' => $paciente])
            ->assertSee($orden->numero)
            ->assertSee('Tamiz · Asignado')
            ->assertSee('Independiente');
    });

    it('abre la pestaña de órdenes desde la URL y muestra el botón según el permiso', function (Rol $rol, bool $boton) {
        $paciente = Paciente::factory()->create();

        $prueba = Livewire::withQueryParams(['seccion' => 'ordenes'])
            ->actingAs(usuarioDeOrdenesEnPantalla($rol))
            ->test(FormularioPaciente::class, ['paciente' => $paciente])
            ->assertSet('seccion', 'ordenes')
            ->assertSee('todavía no tiene órdenes');

        $boton
            ? $prueba->assertSee(route('pacientes.ordenes.crear', $paciente))
            : $prueba->assertDontSee(route('pacientes.ordenes.crear', $paciente));
    })->with([
        'registrador' => [Rol::Registrador, true],
        'doctora' => [Rol::Profesional, false],
    ]);

    it('deshabilita «Nueva orden» si el registro está incompleto', function () {
        $paciente = Paciente::factory()->create();
        $paciente->forceFill(['registro_completo' => false, 'foto_ruta' => null])->save();

        Livewire::actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioPaciente::class, ['paciente' => $paciente])
            ->assertSee('Complete el registro para poder crearle una orden.')
            ->assertDontSee(route('pacientes.ordenes.crear', $paciente));
    });

    it('ignora una sección desconocida en la URL', function () {
        Livewire::withQueryParams(['seccion' => 'hc'])
            ->actingAs(usuarioDeOrdenesEnPantalla())
            ->test(FormularioPaciente::class, ['paciente' => Paciente::factory()->create()])
            ->assertSet('seccion', 'historial');
    });
});
