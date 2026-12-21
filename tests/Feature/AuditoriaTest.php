<?php

use App\Enums\Rol;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use App\Support\Auditoria\PresentacionAuditoria;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Models\Audit;

it('guarda la auditoría en la tabla "auditoria"', function () {
    expect((new Audit)->getTable())->toBe('auditoria');
});

it('registra la creación y la edición de un usuario con valor anterior y nuevo', function () {
    $usuario = User::factory()->create(['name' => 'Nombre anterior']);
    $usuario->update(['name' => 'Nombre nuevo']);

    $edicion = $usuario->audits()->where('event', 'updated')->sole();

    expect($usuario->audits()->where('event', 'created')->exists())->toBeTrue()
        ->and($edicion->old_values)->toBe(['name' => 'Nombre anterior'])
        ->and($edicion->new_values)->toBe(['name' => 'Nombre nuevo']);
});

it('registra quién hizo el cambio', function () {
    $autor = User::factory()->create();
    $usuario = User::factory()->create();

    $this->actingAs($autor);
    $usuario->update(['name' => 'Cambiado por el autor']);

    expect($usuario->audits()->where('event', 'updated')->sole()->user_id)->toBe($autor->id);
});

it('nunca copia la contraseña a la auditoría', function () {
    $usuario = User::factory()->create();
    $usuario->update(['password' => 'Otra-Clave-Segura-1']);

    $valores = $usuario->audits()->get()->flatMap(fn (Audit $a) => array_keys($a->old_values + $a->new_values));

    expect($valores)->not->toContain('password')->not->toContain('remember_token');
});

it('registra que cambió la contraseña, quién la cambió y cuándo, sin guardar el valor', function () {
    $autor = User::factory()->create();
    $usuario = User::factory()->create();

    $this->actingAs($autor);
    $usuario->update(['password' => 'Otra-Clave-Segura-1']);

    $cambio = $usuario->audits()->where('event', User::EVENTO_CONTRASENA)->sole();
    $todo = $usuario->audits()->get()->map(fn (Audit $a) => json_encode([$a->old_values, $a->new_values]))->implode(' ');

    expect($cambio->user_id)->toBe($autor->id)
        ->and($cambio->new_values)->toBe(['contraseña' => DatoReservado::TEXTO])
        ->and($todo)->not->toContain('Otra-Clave-Segura-1')->not->toContain($usuario->password)
        ->and(PresentacionAuditoria::accion(User::EVENTO_CONTRASENA, $cambio->new_values))->toBe('Cambió contraseña')
        ->and(collect(PresentacionAuditoria::campos(User::class, $cambio->old_values, $cambio->new_values))->every(fn (array $f) => $f['reservado']))->toBeTrue();
});

it('no registra un cambio de contraseña cuando la contraseña no cambia', function () {
    $usuario = User::factory()->create();
    $usuario->update(['name' => 'Otro nombre']);

    expect($usuario->audits()->where('event', User::EVENTO_CONTRASENA)->exists())->toBeFalse();
});

it('registra la asignación y el retiro de roles', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $usuario = User::factory()->create();

    $usuario->assignRole(Rol::Registrador->value);
    $usuario->removeRole(Rol::Registrador->value);

    $asignado = $usuario->audits()->where('event', 'rol_asignado')->sole();
    $retirado = $usuario->audits()->where('event', 'rol_retirado')->sole();

    expect($asignado->new_values)->toBe(['roles' => ['registrador']])
        ->and($retirado->old_values)->toBe(['roles' => ['registrador']]);
});

it('impide modificar o borrar registros de auditoría desde la base de datos', function (string $sentencia) {
    User::factory()->create();

    expect(fn () => DB::statement($sentencia))
        ->toThrow(QueryException::class, 'solo inserción');
})->with([
    'UPDATE' => "update auditoria set event = 'alterado'",
    'DELETE' => 'delete from auditoria',
]);
