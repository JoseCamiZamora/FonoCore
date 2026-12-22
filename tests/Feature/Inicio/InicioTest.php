<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Enums\EstadoExamen;
use App\Enums\Firmante;
use App\Enums\Rol;
use App\Enums\TipoTextoLegal;
use App\Livewire\Inicio;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\TextoLegal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TextosLegalesSeeder;
use Livewire\Livewire;

/*
 * HC-F5-06: Inicio por permisos (maqueta aprobada el 17 de diciembre de 2026).
 */

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, TextosLegalesSeeder::class]);
    $this->travelTo('2026-12-14 07:00:00'); // lunes

    $this->doctora = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->profesional->forceFill(['firma_ruta' => 'firmas/prueba.png', 'firma_sha256' => str_repeat('a', 64)])->save();
    $this->registrador = User::factory()->create(['name' => 'Luis Ríos'])->assignRole(Rol::Registrador->value);
    Disponibilidad::factory()->for($this->profesional)->el('2026-12-14')->create();
    PlantillaExamen::factory()->create();
});

function ordenDeInicio(string $nombre, bool $firmada = true): Orden
{
    $orden = Orden::factory()->for(Paciente::factory()->create(['primer_nombre' => $nombre, 'primer_apellido' => 'Prueba', 'segundo_apellido' => null]), 'paciente')->conTamiz()->create();

    if ($firmada) {
        foreach (TipoTextoLegal::cases() as $tipo) {
            $orden->consentimientos()->create([
                'tipo' => $tipo, 'texto_legal_id' => TextoLegal::vigente($tipo)?->id, 'firmante' => Firmante::Paciente,
                'firmante_nombre' => $nombre, 'firmante_documento' => '1', 'firma_ruta' => 'x.png',
                'firma_sha256' => str_repeat('b', 64), 'firmado_en' => now(), 'registrado_por' => User::factory()->create()->id,
            ]);
        }
    }

    return $orden;
}

function citaDeInicio(Orden $orden, Profesional $profesional, string $hora): Cita
{
    return app(AgendarExamenes::class)($orden, $orden->examenes()->pluck('id')->all(), $profesional, CarbonImmutable::parse("2026-12-14 {$hora}"));
}

it('la doctora ve sus citas de hoy con lo que sigue en cada una, y abre la historia desde ahí', function () {
    $firmada = citaDeInicio(ordenDeInicio('Laura'), $this->profesional, '08:00');
    citaDeInicio(ordenDeInicio('Carlos', firmada: false), $this->profesional, '08:40');
    $examen = $firmada->examenes->sole();

    Livewire::actingAs($this->doctora)->test(Inicio::class)
        ->assertSee('Buenos días, Ana')
        ->assertSee('Sus citas de hoy')
        ->assertSee('Laura Prueba')->assertSee('Abrir Tamiz')
        ->assertSee('Carlos Prueba')->assertSee('Falta la firma')
        ->assertDontSee('Citas que siguen hoy')
        ->call('abrirHistoria', $firmada->id, $examen->id)
        ->assertRedirect(route('hc.diligenciar', $examen));

    expect($examen->fresh()->estado)->toBe(EstadoExamen::EnProceso);

    Livewire::actingAs($this->doctora)->test(Inicio::class)
        ->assertSee('Continuar Tamiz')
        ->assertSee('Historias sin cerrar');
});

it('la doctora no abre historias de citas que no son suyas', function () {
    $otra = Profesional::factory()->for(User::factory()->create()->assignRole(Rol::Profesional->value), 'usuario')->create();
    Disponibilidad::factory()->for($otra)->el('2026-12-14')->create();
    $cita = citaDeInicio(ordenDeInicio('Laura'), $otra, '08:00');

    Livewire::actingAs($this->doctora)->test(Inicio::class)
        ->assertDontSee('Laura Prueba')
        ->call('abrirHistoria', $cita->id, $cita->examenes->sole()->id)
        ->assertNotFound();
});

it('el Registrador ve las citas de todas, lo que falta firmar y lo pendiente', function () {
    citaDeInicio(ordenDeInicio('Laura'), $this->profesional, '08:00');
    citaDeInicio(ordenDeInicio('Carlos', firmada: false), $this->profesional, '08:40');
    ordenDeInicio('Sofía'); // Sin cita.
    Paciente::factory()->create()->forceFill(['registro_completo' => false, 'foto_ruta' => null])->save();

    Livewire::actingAs($this->registrador)->test(Inicio::class)
        ->assertSee('Citas que siguen hoy')
        ->assertSee('Laura Prueba')->assertSee('Todo listo')
        ->assertSee('Carlos Prueba')->assertSee('Falta la firma')
        ->assertSee('con Ana Torres')
        ->assertSee('1 examen sin cita')
        ->assertSee('1 registro incompleto')
        ->assertSee('Horas libres')
        ->assertDontSee('Sus citas de hoy');
});

it('el buscador abre la ficha del paciente, o el registro si no existe', function () {
    $paciente = Paciente::factory()->create(['numero_documento' => '1099000777']);

    Livewire::actingAs($this->registrador)->test(Inicio::class)
        ->set('documento', '1.099.000.777')->call('buscarDocumento')
        ->assertRedirect(route('pacientes.editar', $paciente));

    Livewire::actingAs($this->registrador)->test(Inicio::class)
        ->set('documento', '555')->call('buscarDocumento')
        ->assertRedirect(route('pacientes.registrar'));

    Livewire::actingAs($this->registrador)->test(Inicio::class)
        ->set('documento', ' ')->call('buscarDocumento')
        ->assertHasErrors('documento');
});

it('solo la abre quien entra al área interna', function (Rol $rol, int $estado) {
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : [])->assignRole($rol->value);

    $this->actingAs($usuario)->get(route('inicio'))->assertStatus($estado);
})->with([
    'doctora' => [Rol::Profesional, 200],
    'registrador' => [Rol::Registrador, 200],
    'super admin' => [Rol::SuperAdmin, 403],
    'empresa' => [Rol::Empresa, 403],
]);

it('«Publicar horas» de un día abre la disponibilidad con esa fecha', function () {
    Livewire::actingAs($this->doctora)->test(Inicio::class)
        ->assertSeeHtml(e(route('agenda.disponibilidad', ['semana' => '2026-12-15'])))
        ->assertSeeHtml(e(route('agenda.disponibilidad', ['semana' => '2026-12-16'])));
});
