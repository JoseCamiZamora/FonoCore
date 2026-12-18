<?php

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;

/*
| Las páginas de error son de FonoCore, en español y con salida: quien llega por un enlace viejo o sin permiso
| no queda atrapado en una página en blanco.
*/

it('una dirección que no existe muestra la página de FonoCore con salida al inicio', function () {
    $this->get('/no-existe-esta-pagina')
        ->assertNotFound()
        ->assertSee('No encontramos esta página')
        ->assertSee('Volver al inicio');
});

it('sin permiso explica qué pasa y a quién pedirlo', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $registrador = User::factory()->create()->assignRole(Rol::Registrador->value);

    $this->actingAs($registrador)->get(route('admin.usuarios.index'))
        ->assertForbidden()
        ->assertSee('No tiene permiso para ver esto')
        ->assertSee('pídaselo al administrador');
});

it('cada página de error tiene su texto en español', function (int $codigo, string $titulo) {
    expect(view("errors.{$codigo}")->render())->toContain($titulo)->toContain('lang="es"');
})->with([
    [403, 'No tiene permiso'],
    [404, 'No encontramos esta página'],
    [419, 'La página venció'],
    [429, 'Demasiados intentos'],
    [500, 'Algo falló'],
    [503, 'mantenimiento'],
]);
