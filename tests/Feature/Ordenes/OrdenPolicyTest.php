<?php

use App\Enums\Permiso;
use App\Enums\Rol;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

function usuarioDeOrdenes(Rol $rol): User
{
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : []);

    return $usuario->assignRole($rol->value);
}

it('deja ver y crear órdenes según el permiso', function (Rol $rol, bool $ve, bool $crea) {
    $usuario = usuarioDeOrdenes($rol);
    $orden = Orden::factory()->conTamiz()->create();
    $examen = $orden->examenes()->sole();

    expect($usuario->can('viewAny', Orden::class))->toBe($ve)
        ->and($usuario->can('view', $orden))->toBe($ve)
        ->and($usuario->can('view', $examen))->toBe($ve)
        ->and($usuario->can('create', Orden::class))->toBe($crea);
})->with([
    'registrador: ve y crea' => [Rol::Registrador, true, true],
    'doctora: ve, no crea sin el permiso' => [Rol::Profesional, true, false],
    'super admin: no las ve' => [Rol::SuperAdmin, false, false],
    'empresa: no las ve' => [Rol::Empresa, false, false],
]);

it('la doctora crea órdenes si se le da el permiso', function () {
    $doctora = usuarioDeOrdenes(Rol::Profesional)->givePermissionTo(Permiso::GestionarOrdenes->value);

    expect($doctora->can('create', Orden::class))->toBeTrue();
});

it('nadie edita ni borra órdenes ni exámenes en el piloto', function () {
    $registrador = usuarioDeOrdenes(Rol::Registrador);
    $orden = Orden::factory()->conTamiz()->create();
    $examen = $orden->examenes()->sole();

    foreach (['update', 'delete', 'restore', 'forceDelete'] as $accion) {
        expect($registrador->can($accion, $orden))->toBeFalse()
            ->and($registrador->can($accion, $examen))->toBeFalse();
    }

    expect($registrador->can('create', Examen::class))->toBeFalse();
});
