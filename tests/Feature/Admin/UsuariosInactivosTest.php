<?php

use App\Enums\Permiso;
use App\Enums\Rol;
use App\Models\Empresa;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

it('crea los usuarios activos y no deja cambiar "activo" por asignación en bloque', function () {
    $usuario = User::factory()->create();
    $usuario->fill(['activo' => false])->save();

    expect($usuario->refresh()->activo)->toBeTrue();
});

it('no deja iniciar sesión a un usuario inactivo y le dice por qué solo con la contraseña correcta', function () {
    $usuario = User::factory()->inactivo()->create()->assignRole(Rol::Registrador->value);

    Volt::test('auth.login')
        ->set('email', $usuario->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors(['email' => User::MENSAJE_INACTIVO]);

    Volt::test('auth.login')
        ->set('email', $usuario->email)
        ->set('password', 'otra-clave')
        ->call('login')
        ->assertHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

it('cierra la sesión abierta de un usuario que desactivan', function () {
    $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);
    $this->actingAs($usuario)->get(route('inicio'))->assertOk();

    $usuario->forceFill(['activo' => false])->save();

    $this->get(route('inicio'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', User::MENSAJE_INACTIVO);
    $this->assertGuest();
});

it('no envía enlaces para restablecer la contraseña a un usuario inactivo', function () {
    Notification::fake();
    $inactivo = User::factory()->inactivo()->create();
    $activo = User::factory()->create();

    Volt::test('auth.forgot-password')->set('email', $inactivo->email)->call('sendPasswordResetLink');
    Volt::test('auth.forgot-password')->set('email', $activo->email)->call('sendPasswordResetLink');

    Notification::assertNotSentTo($inactivo, ResetPassword::class);
    Notification::assertSentTo($activo, ResetPassword::class);
});

it('liga el usuario del portal a una empresa existente', function () {
    $empresa = Empresa::factory()->create();
    $usuario = User::factory()->create();
    $usuario->forceFill(['empresa_id' => $empresa->id])->save();

    expect($usuario->empresa->is($empresa))->toBeTrue()
        ->and(fn () => $usuario->forceFill(['empresa_id' => 999999])->save())->toThrow(QueryException::class);
});

it('da el permiso de profesionales solo al super admin', function () {
    $conPermiso = collect(Rol::cases())
        ->filter(fn (Rol $rol) => in_array(Permiso::GestionarProfesionales, $rol->permisos(), true))
        ->values()
        ->all();

    expect($conPermiso)->toBe([Rol::SuperAdmin]);
});

it('deja ver, editar y cambiar el estado de usuarios inactivos solo a quien gestiona lo inactivo', function () {
    $admin = User::factory()->create()->assignRole(Rol::SuperAdmin->value);
    $registrador = User::factory()->create()->assignRole(Rol::Registrador->value);
    $inactivo = User::factory()->inactivo()->create();

    expect($admin->can('update', $inactivo))->toBeTrue()
        ->and($admin->can('cambiarEstado', $inactivo))->toBeTrue()
        ->and($registrador->can('update', $inactivo))->toBeFalse()
        ->and($registrador->can('cambiarEstado', $registrador))->toBeFalse()
        ->and($admin->can('delete', $inactivo))->toBeFalse();
});
