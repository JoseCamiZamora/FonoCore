<?php

use App\Enums\Rol;
use App\Models\Paciente;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->disco = Storage::fake((string) config('registro.disco_archivos'));

    $this->paciente = Paciente::factory()->create(['tiene_discapacidad' => true]);
    $this->paciente->forceFill([
        'foto_ruta' => 'pacientes/fotos/a.jpg',
        'certificado_discapacidad_ruta' => 'pacientes/certificados/b.pdf',
    ])->save();

    $this->disco->put('pacientes/fotos/a.jpg', 'foto');
    $this->disco->put('pacientes/certificados/b.pdf', 'certificado');
});

it('sirve la foto y el certificado solo a quien ve pacientes', function (Rol $rol, int $estado) {
    $usuario = User::factory()->create()->assignRole($rol->value);

    $this->actingAs($usuario)->get(route('archivos.paciente.foto', $this->paciente))->assertStatus($estado);
    $this->actingAs($usuario)->get(route('archivos.paciente.certificado', $this->paciente))->assertStatus($estado);
})->with([
    'registrador' => [Rol::Registrador, 200],
    'profesional' => [Rol::Profesional, 200],
    'super admin' => [Rol::SuperAdmin, 403],
    'empresa' => [Rol::Empresa, 403],
]);

it('no la cachea en el navegador', function () {
    $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);

    expect($this->actingAs($usuario)->get(route('archivos.paciente.foto', $this->paciente))->headers->get('Cache-Control'))
        ->toContain('no-store');
});

it('exige sesión', function () {
    $this->get(route('archivos.paciente.foto', $this->paciente))->assertRedirect(route('login'));
});

it('responde 404 si el paciente no tiene el archivo', function () {
    $sinCertificado = Paciente::factory()->create();

    $this->actingAs(User::factory()->create()->assignRole(Rol::Registrador->value))
        ->get(route('archivos.paciente.certificado', $sinCertificado))
        ->assertNotFound();
});

it('deja ver pacientes y sus archivos al área interna, no al super admin ni a la empresa', function (Rol $rol, bool $puede) {
    $usuario = User::factory()->create()->assignRole($rol->value);

    expect($usuario->can('viewAny', Paciente::class))->toBe($puede)
        ->and($usuario->can('create', Paciente::class))->toBe($puede)
        ->and($usuario->can('update', $this->paciente))->toBe($puede)
        ->and($usuario->can('verArchivos', $this->paciente))->toBe($puede)
        ->and($usuario->can('delete', $this->paciente))->toBeFalse();
})->with([
    'registrador' => [Rol::Registrador, true],
    'profesional' => [Rol::Profesional, true],
    'super admin' => [Rol::SuperAdmin, false],
    'empresa' => [Rol::Empresa, false],
]);
