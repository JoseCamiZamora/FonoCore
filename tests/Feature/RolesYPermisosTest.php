<?php

use App\Enums\Permiso;
use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

it('crea exactamente los cuatro roles acordados', function () {
    expect(Role::pluck('name')->sort()->values()->all())
        ->toBe(['empresa', 'profesional', 'registrador', 'super_admin']);
});

it('es idempotente: ejecutarlo de nuevo no duplica nada', function () {
    $this->seed(RolesYPermisosSeeder::class);

    expect(Role::count())->toBe(count(Rol::cases()))
        ->and(Permission::count())->toBe(count(Permiso::cases()));
});

it('no da al super admin ningún permiso sobre contenido clínico', function () {
    $admin = User::factory()->create()->assignRole(Rol::SuperAdmin->value);

    expect($admin->can(Permiso::VerHistoriaClinica->value))->toBeFalse()
        ->and($admin->can(Permiso::DiligenciarHistoriaClinica->value))->toBeFalse()
        ->and($admin->can(Permiso::GestionarUsuarios->value))->toBeTrue();
});

it('deja la historia clínica solo a la profesional', function () {
    $conAccesoClinico = collect(Rol::cases())
        ->filter(fn (Rol $rol) => in_array(Permiso::VerHistoriaClinica, $rol->permisos(), true))
        ->values()
        ->all();

    expect($conAccesoClinico)->toBe([Rol::Profesional]);
});

it('permite al registrador registrar y agendar, pero no abrir la HC', function () {
    $registrador = User::factory()->create()->assignRole(Rol::Registrador->value);

    expect($registrador->can(Permiso::GestionarPacientes->value))->toBeTrue()
        ->and($registrador->can(Permiso::GestionarAgenda->value))->toBeTrue()
        ->and($registrador->can(Permiso::VerHistoriaClinica->value))->toBeFalse();
});

it('limita a la empresa a descargar sus certificados', function () {
    $empresa = User::factory()->create()->assignRole(Rol::Empresa->value);

    expect($empresa->getAllPermissions()->pluck('name')->all())
        ->toBe([Permiso::DescargarCertificadosPropios->value]);
});

it('deja gestionar empresas al super admin, al registrador y a la profesional, pero no a la empresa', function () {
    $conEmpresas = collect(Rol::cases())
        ->filter(fn (Rol $rol) => in_array(Permiso::GestionarEmpresas, $rol->permisos(), true))
        ->values()
        ->all();

    expect($conEmpresas)->toBe([Rol::SuperAdmin, Rol::Registrador, Rol::Profesional]);
});

it('deja lo inactivo (ver, desactivar y reactivar) solo al super admin', function () {
    $conInactivos = collect(Rol::cases())
        ->filter(fn (Rol $rol) => in_array(Permiso::GestionarInactivos, $rol->permisos(), true))
        ->values()
        ->all();

    expect($conInactivos)->toBe([Rol::SuperAdmin]);
});
