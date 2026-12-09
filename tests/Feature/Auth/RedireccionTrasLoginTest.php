<?php

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Volt\Volt;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

function iniciarSesion(User $usuario): Testable
{
    return Volt::test('auth.login')
        ->set('email', $usuario->email)
        ->set('password', 'password')
        ->call('login');
}

it('lleva a cada rol al inicio de su área', function (Rol $rol, string $ruta) {
    $usuario = User::factory()->create()->assignRole($rol->value);

    iniciarSesion($usuario)
        ->assertHasNoErrors()
        ->assertRedirect(route($ruta, absolute: false));

    $this->assertAuthenticatedAs($usuario);
})->with([
    'super admin' => [Rol::SuperAdmin, 'admin.inicio'],
    'registrador' => [Rol::Registrador, 'inicio'],
    'profesional' => [Rol::Profesional, 'inicio'],
    'empresa' => [Rol::Empresa, 'portal.inicio'],
]);

it('ignora la URL pretendida si el usuario no tiene permiso para abrirla', function () {
    $empresa = User::factory()->create()->assignRole(Rol::Empresa->value);
    session()->put('url.intended', url('/'));

    iniciarSesion($empresa)->assertRedirect(route('portal.inicio', absolute: false));
});

it('respeta la URL pretendida cuando el usuario sí puede abrirla', function () {
    $empresa = User::factory()->create()->assignRole(Rol::Empresa->value);
    session()->put('url.intended', url('/settings/password'));

    iniciarSesion($empresa)->assertRedirect(url('/settings/password'));
});

it('no deja la sesión abierta a un usuario sin rol', function () {
    $sinRol = User::factory()->create();

    iniciarSesion($sinRol)->assertHasErrors('email');

    $this->assertGuest();
});

it('lleva al inicio de su área a un usuario con sesión que abre el login', function (Rol $rol, string $ruta) {
    $usuario = User::factory()->create()->assignRole($rol->value);

    $this->actingAs($usuario)->get(route('login'))->assertRedirect(route($ruta));
})->with([
    'super admin' => [Rol::SuperAdmin, 'admin.inicio'],
    'registrador' => [Rol::Registrador, 'inicio'],
    'empresa' => [Rol::Empresa, 'portal.inicio'],
]);
