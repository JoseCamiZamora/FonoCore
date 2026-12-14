<?php

use App\Enums\Rol;
use App\Models\Consentimiento;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\TextoLegal;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

function usuarioDeConsentimientos(Rol $rol): User
{
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : []);

    return $usuario->assignRole($rol->value);
}

it('deja ver y registrar consentimientos según el permiso', function (Rol $rol, bool $ve, bool $registra) {
    $usuario = usuarioDeConsentimientos($rol);
    $orden = Orden::factory()->create();

    expect($usuario->can('viewAny', Consentimiento::class))->toBe($ve)
        ->and($usuario->can('verFirma', [Consentimiento::class, $orden]))->toBe($ve)
        ->and($usuario->can('viewAny', TextoLegal::class))->toBe($ve)
        ->and($usuario->can('create', Consentimiento::class))->toBe($registra);
})->with([
    'registrador: ve y registra' => [Rol::Registrador, true, true],
    'doctora: ve, no registra' => [Rol::Profesional, true, false],
    'super admin: no los ve' => [Rol::SuperAdmin, false, false],
    'empresa: no los ve' => [Rol::Empresa, false, false],
]);

it('nadie crea textos legales desde la aplicación', function () {
    expect(usuarioDeConsentimientos(Rol::SuperAdmin)->can('create', TextoLegal::class))->toBeFalse()
        ->and(usuarioDeConsentimientos(Rol::Registrador)->can('create', TextoLegal::class))->toBeFalse();
});
