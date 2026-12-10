<?php

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Livewire;
use Spatie\Permission\Middleware\PermissionMiddleware;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

/*
| Matriz de acceso a los grupos de rutas (plan §3.3, CLAUDE.md §2.6).
| Cada fila: rol, ruta de inicio del área y código HTTP esperado.
*/
dataset('matriz de acceso', [
    'super admin entra a admin' => [Rol::SuperAdmin, 'admin.inicio', 200],
    'super admin no entra al área interna (contenido clínico)' => [Rol::SuperAdmin, 'inicio', 403],
    'super admin no entra al portal' => [Rol::SuperAdmin, 'portal.inicio', 403],

    'registrador entra al área interna' => [Rol::Registrador, 'inicio', 200],
    'registrador no entra a admin' => [Rol::Registrador, 'admin.inicio', 403],
    'registrador no entra al portal' => [Rol::Registrador, 'portal.inicio', 403],

    'profesional entra al área interna' => [Rol::Profesional, 'inicio', 200],
    'profesional no entra a admin' => [Rol::Profesional, 'admin.inicio', 403],
    'profesional no entra al portal' => [Rol::Profesional, 'portal.inicio', 403],

    'empresa entra al portal' => [Rol::Empresa, 'portal.inicio', 200],
    'empresa no entra al área interna' => [Rol::Empresa, 'inicio', 403],
    'empresa no entra a admin' => [Rol::Empresa, 'admin.inicio', 403],
]);

it('aplica la matriz de acceso por permiso', function (Rol $rol, string $ruta, int $estado) {
    $usuario = User::factory()->create()->assignRole($rol->value);

    $this->actingAs($usuario)->get(route($ruta))->assertStatus($estado);
})->with('matriz de acceso');

it('envía al login a quien no tiene sesión', function (string $ruta) {
    $this->get(route($ruta))->assertRedirect(route('login'));
})->with(['inicio', 'admin.inicio', 'portal.inicio']);

it('no deja entrar a ningún área a un usuario sin rol', function (string $ruta) {
    $this->actingAs(User::factory()->create())->get(route($ruta))->assertForbidden();
})->with(['inicio', 'admin.inicio', 'portal.inicio']);

it('deja a cualquier usuario autenticado en sus ajustes de cuenta', function (Rol $rol) {
    $usuario = User::factory()->create()->assignRole($rol->value);

    $this->actingAs($usuario)->get(route('settings.profile'))->assertOk();
})->with(Rol::cases());

it('muestra en el menú solo las áreas a las que el usuario tiene acceso', function () {
    $empresa = User::factory()->create()->assignRole(Rol::Empresa->value);

    $this->actingAs($empresa)->get(route('portal.inicio'))
        ->assertSee(route('portal.inicio'))
        ->assertDontSee(route('admin.inicio'))
        ->assertDontSee('>Inicio<', false);
});

it('vuelve a exigir el permiso del grupo en las peticiones de Livewire', function () {
    expect(Livewire::getPersistentMiddleware())->toContain(PermissionMiddleware::class);
});
