<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Agenda\CancelarCita;
use App\Actions\Agenda\SacarExamenDeCita;
use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Agenda\Agenda;
use App\Livewire\Agenda\Pendientes;
use App\Livewire\Registro\Ordenes\OrdenesPaciente;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Profesional;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Tamiz y Voz en la misma cita, y el trabajador se va después de empezar Tamiz: la cita ya no se puede cambiar
| completa, así que Voz se pasa a otra fecha o se cancela solo (SacarExamenDeCita).
*/

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00');

    $this->doctora = User::factory()->create()->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->registrador = User::factory()->create()->assignRole(Rol::Registrador->value);
    Disponibilidad::factory()->for($this->profesional)->el('2026-12-14')->create();

    $this->orden = Orden::factory()->conTamiz()->create();
    $this->voz = $this->orden->examenes()->create([
        'tipo_examen_id' => OrdenFactory::tipoExamen('voz')->id,
        'enfasis_id' => OrdenFactory::enfasis('sistema_fonatorio')->id,
    ]);
    $this->cita = app(AgendarExamenes::class)($this->orden, $this->orden->examenes()->pluck('id')->all(), $this->profesional, CarbonImmutable::parse('2026-12-14 08:00'));
    $this->tamiz = $this->orden->examenes()->where('id', '!=', $this->voz->id)->sole();
});

function empezarTamiz(Examen $tamiz): void
{
    $tamiz->forceFill(['estado' => EstadoExamen::EnProceso])->save();
}

it('solo aplica cuando la atención de la cita ya empezó con otro examen', function () {
    expect($this->voz->fresh()->quedoPendienteEnSuCita())->toBeFalse()
        ->and(fn () => app(SacarExamenDeCita::class)($this->voz, 'aplazado', 'Motivo'))->toThrow(ValidationException::class, 'completa');

    empezarTamiz($this->tamiz);

    expect($this->voz->fresh()->quedoPendienteEnSuCita())->toBeTrue()
        ->and($this->tamiz->fresh()->quedoPendienteEnSuCita())->toBeFalse()
        ->and(Cita::find($this->cita->id)->sePuedeCambiar())->toBeFalse();
});

it('lo pasa a otra fecha: queda Aplazado, sin cita, y se vuelve a agendar con la misma orden', function () {
    empezarTamiz($this->tamiz);

    app(SacarExamenDeCita::class)($this->voz, 'aplazado', 'El trabajador tuvo que irse');

    $voz = $this->voz->fresh();
    expect($voz)->estado->toBe(EstadoExamen::Aplazado)->cita_id->toBeNull()->profesional_id->toBeNull()
        ->motivo_aplazamiento->toBe('El trabajador tuvo que irse')
        ->and($voz->audits()->latest('id')->first()->new_values['motivo_aplazamiento'])->toBe(DatoReservado::TEXTO)
        ->and($this->cita->fresh()->estado)->toBe(EstadoCita::Programada)
        ->and($this->tamiz->fresh()->cita_id)->toBe($this->cita->id)
        ->and($voz->sePuedeAgendar())->toBeTrue();

    $nueva = app(AgendarExamenes::class)($this->orden, [$voz->id], $this->profesional, CarbonImmutable::parse('2026-12-14 10:00'));
    expect($voz->fresh())->estado->toBe(EstadoExamen::Asignado)->cita_id->toBe($nueva->id);
});

it('lo cancela: queda Cancelado con su motivo y conserva la cita', function () {
    $this->tamiz->forceFill(['estado' => EstadoExamen::EnProceso])->save();
    $this->tamiz->forceFill(['estado' => EstadoExamen::Cancelado])->save();

    app(SacarExamenDeCita::class)($this->voz, 'cancelado', 'No volverá');

    expect($this->voz->fresh())->estado->toBe(EstadoExamen::Cancelado)->cita_id->toBe($this->cita->id)->motivo_cancelacion->toBe('No volverá')
        ->and(fn () => app(SacarExamenDeCita::class)($this->voz, 'aplazado', 'Otra vez'))->toThrow(ValidationException::class);
});

it('exige el destino y el motivo', function (?string $destino, ?string $motivo, string $campo) {
    empezarTamiz($this->tamiz);

    expect(fn () => app(SacarExamenDeCita::class)($this->voz, $destino, $motivo))->toThrow(ValidationException::class)
        ->and($this->voz->fresh()->estado)->toBe(EstadoExamen::Asignado);

    try {
        app(SacarExamenDeCita::class)($this->voz, $destino, $motivo);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($campo);
    }
})->with([
    'sin destino' => [null, 'Motivo', 'destino'],
    'destino que no aplica' => ['cerrado', 'Motivo', 'destino'],
    'sin motivo' => ['aplazado', '  ', 'motivo'],
]);

it('se hace desde la agenda, los pendientes y las órdenes del paciente', function () {
    empezarTamiz($this->tamiz);

    Livewire::actingAs($this->registrador)->test(Agenda::class)
        ->set('profesionalId', (string) $this->profesional->id)
        ->set('citaId', $this->cita->id)
        ->assertSee('Otra fecha o cancelar')
        ->call('abrirSacarExamen', $this->voz->id)
        ->call('sacarExamen')
        ->assertHasErrors(['destino', 'motivo'])
        ->set('destinoExamen', 'aplazado')->set('motivoSacar', 'Se fue')
        ->call('sacarExamen')
        ->assertHasNoErrors()
        ->assertSee('quedó Aplazado');

    expect($this->voz->fresh()->estado)->toBe(EstadoExamen::Aplazado);
});

it('desde pendientes y la ficha del paciente', function () {
    empezarTamiz($this->tamiz);

    Livewire::actingAs($this->registrador)->test(Pendientes::class)
        ->assertSee('Otra fecha o cancelar')
        ->call('abrirSacarExamen', $this->voz->id)
        ->set('destinoExamen', 'cancelado')->set('motivoSacar', 'No volverá')
        ->call('sacarExamen')
        ->assertSee('Examen cancelado');

    expect($this->voz->fresh()->estado)->toBe(EstadoExamen::Cancelado);

    Livewire::actingAs($this->registrador)->test(OrdenesPaciente::class, ['paciente' => $this->orden->paciente])
        ->assertDontSee('Otra fecha o cancelar');
});

it('la Doctora no toca exámenes de la agenda de otra, ni la Empresa entra', function () {
    empezarTamiz($this->tamiz);
    $otra = User::factory()->create()->assignRole(Rol::Profesional->value);
    Profesional::factory()->for($otra, 'usuario')->create();

    Livewire::actingAs($otra)->test(Agenda::class)->call('abrirSacarExamen', $this->voz->id)->assertNotFound();
    expect($this->voz->fresh()->estado)->toBe(EstadoExamen::Asignado);
});

it('no cambia lo que ya hacía la cita completa', function () {
    app(CancelarCita::class)($this->cita, 'aplazado', 'Avisó que no viene');

    expect($this->orden->examenes()->pluck('estado')->unique()->all())->toBe([EstadoExamen::Aplazado]);
});
