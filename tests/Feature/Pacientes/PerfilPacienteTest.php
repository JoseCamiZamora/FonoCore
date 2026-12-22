<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Registro\Pacientes\FormularioPaciente;
use App\Livewire\Registro\Pacientes\PerfilPaciente;
use App\Models\AudiometriaBase;
use App\Models\Disponibilidad;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\User;
use App\Support\Documentos\ContenidoCertificado;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Perfil del paciente (decisión del 21 dic 2026): historial, historias clínicas y documentos, con la reserva de la HC.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();
    $this->travelTo('2026-12-15 11:18:00');

    $this->profesional = profesionalConFirma();
    $this->doctora = $this->profesional->usuario;
    $this->actingAs($this->doctora);
    $this->examen = historiaCerrada('tamiz', $this->profesional);
    $this->paciente = $this->examen->orden->paciente;
    $this->resultado = ContenidoCertificado::vigente($this->examen)['resultado']->etiqueta();
    $this->documento = $this->examen->documentos()->where('tipo', 'historia')->sole();
});

function perfilComo(User $usuario, Paciente $paciente, string $seccion = 'historial')
{
    return Livewire::actingAs($usuario)->test(PerfilPaciente::class, ['paciente' => $paciente, 'seccion' => $seccion]);
}

function registradorDelPerfil(): User
{
    return User::factory()->create()->assignRole(Rol::Registrador->value);
}

describe('historial', function () {
    it('la doctora ve la historia cerrada con su resultado, la historia y el PDF', function () {
        perfilComo($this->doctora, $this->paciente)
            ->assertSee('Registro del paciente')
            ->assertSee("Orden {$this->examen->orden->numero} creada")
            ->assertSee('Historia cerrada · '.$this->examen->tipoExamen->nombre)
            ->assertSee("Resultado: {$this->resultado}")
            ->assertSee(route('hc.ver', $this->examen))
            ->assertSee(route('hc.documento', $this->documento));
    });

    it('el registrador ve que se cerró, sin resultado, historia ni PDF', function () {
        perfilComo(registradorDelPerfil(), $this->paciente)
            ->assertSee('Historia cerrada · '.$this->examen->tipoExamen->nombre)
            ->assertDontSee('Resultado:')
            ->assertDontSee(route('hc.ver', $this->examen))
            ->assertDontSee(route('hc.documento', $this->documento))
            ->assertDontSee('notas aclaratorias');
    });

    it('las notas aclaratorias y su motivo solo los ve la doctora', function () {
        app(AgregarNotaAclaratoria::class)($this->examen, $this->doctora, 'SECRETO motivo de la nota', 'Corrección');

        perfilComo($this->doctora, $this->paciente)
            ->assertSee('Nota aclaratoria en '.$this->examen->tipoExamen->nombre)
            ->assertSee('SECRETO motivo de la nota');

        perfilComo(registradorDelPerfil(), $this->paciente)
            ->assertDontSee('Nota aclaratoria')
            ->assertDontSee('SECRETO motivo de la nota');
    });

    it('lo más reciente va primero', function () {
        $this->travelTo('2026-12-18 09:00:00');
        $nueva = Orden::factory()->conTamiz()->for($this->paciente, 'paciente')->create();

        perfilComo($this->doctora, $this->paciente)
            ->assertSeeInOrder(["Orden {$nueva->numero} creada", 'Historia cerrada', "Orden {$this->examen->orden->numero} creada", 'Registro del paciente']);
    });

    it('muestra lo pendiente por agendar con su botón', function () {
        $orden = Orden::factory()->conTamiz()->for($this->paciente, 'paciente')->create();

        perfilComo(registradorDelPerfil(), $this->paciente)
            ->assertSee('Pendiente')
            ->assertSee("de la orden {$orden->numero}, sin cita")
            ->assertSee(route('pacientes.ordenes.agendar', ['paciente' => $this->paciente, 'orden' => $orden]));
    });

    it('en próximas citas solo salen las que tienen algún examen por hacer', function () {
        $orden = Orden::factory()->conTamiz()->for($this->paciente, 'paciente')->create();
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-16')->create();
        $cita = app(AgendarExamenes::class)($orden, $orden->examenes()->pluck('id')->all(), $this->profesional, CarbonImmutable::parse('2026-12-16 08:00'));

        perfilComo($this->doctora, $this->paciente)->assertSee('Próximas citas')->assertSee('16/12/2026 · 08:00');

        // Ya se atendió, aunque la hora de la cita no haya terminado.
        $cita->examenes()->toBase()->update(['estado' => EstadoExamen::Cancelado->value]);
        perfilComo($this->doctora, $this->paciente)->assertDontSee('Próximas citas');
    });

    it('«Ver más» muestra los renglones que faltan', function () {
        config(['registro.perfil.eventos_por_pagina' => 2]);

        perfilComo($this->doctora, $this->paciente)
            ->assertDontSee('Registro del paciente')
            ->assertSee('Ver más')
            ->call('verMas')
            ->assertSee('Registro del paciente');
    });
});

describe('historias clínicas y documentos', function () {
    it('la doctora ve el resultado y los documentos de cada historia', function () {
        perfilComo($this->doctora, $this->paciente, 'historias')
            ->assertSee('Resultado')
            ->assertSee($this->resultado)
            ->assertSee(route('hc.documento', $this->documento));
    });

    it('el registrador ve los exámenes y su estado, sin resultado ni documentos', function () {
        perfilComo(registradorDelPerfil(), $this->paciente, 'historias')
            ->assertSee($this->examen->tipoExamen->nombre)
            ->assertSee('Cerrado')
            ->assertDontSee(route('hc.documento', $this->documento))
            ->assertDontSee(route('hc.ver', $this->examen))
            ->assertSee('solo los ve la profesional');
    });

    it('los PDF de las historias solo salen para la doctora', function () {
        perfilComo($this->doctora, $this->paciente, 'documentos')
            ->assertSee('PDF de las historias')
            ->assertSee(route('hc.documento', $this->documento));

        perfilComo(registradorDelPerfil(), $this->paciente, 'documentos')
            ->assertSee('Firmas del consentimiento')
            ->assertDontSee(route('hc.documento', $this->documento));
    });
});

describe('acceso', function () {
    it('solo lo abre quien ve pacientes', function (Rol $rol) {
        $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => $this->examen->orden->empresa_convenio_id] : [])->assignRole($rol->value);

        Livewire::actingAs($usuario)->test(PerfilPaciente::class, ['paciente' => $this->paciente])->assertForbidden();
    })->with([
        'super admin' => [Rol::SuperAdmin],
        'empresa' => [Rol::Empresa],
    ]);

    it('la ficha abre en el historial y muestra la cabecera con la foto', function () {
        Livewire::actingAs(registradorDelPerfil())
            ->test(FormularioPaciente::class, ['paciente' => $this->paciente])
            ->assertSet('seccion', 'historial')
            ->assertSee(route('archivos.paciente.foto', $this->paciente))
            ->assertSee('Historias clínicas (1)')
            ->assertSee('Todo lo que ha pasado');
    });

    it('la audiometría base solo la ve la doctora en la cabecera', function () {
        if (AudiometriaBase::vigenteDe($this->paciente->id) === null) {
            (new AudiometriaBase)->forceFill(['paciente_id' => $this->paciente->id, 'examen_id' => $this->examen->id, 'vigente' => true, 'vigente_desde' => now()])->save();
        }

        Livewire::actingAs($this->doctora)
            ->test(FormularioPaciente::class, ['paciente' => $this->paciente])
            ->assertSee('Audiometría base');

        Livewire::actingAs(registradorDelPerfil())
            ->test(FormularioPaciente::class, ['paciente' => $this->paciente])
            ->assertDontSee('Audiometría base');
    });
});
