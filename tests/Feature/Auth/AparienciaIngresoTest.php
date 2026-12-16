<?php

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;

/*
 * Ingreso y logo (HC-F5-03): nada de Laravel, modo claro por defecto y modo oscuro a elección.
 */

test('las pantallas de acceso llevan el logo y el estilo de FonoCore', function (string $ruta, array $parametros, string $titulo) {
    $html = $this->get(route($ruta, $parametros))->assertOk()
        ->assertSee($titulo)
        ->assertSee('Historia clínica de fonoaudiología ocupacional')
        ->assertSee('M11 33V11q5-7 10 0t10 0', escape: false)
        ->assertSee('favicon.svg')
        ->getContent();

    expect($html)->not->toContain('Laravel');
})->with([
    'ingreso' => ['login', [], 'Inicie sesión'],
    'recuperar' => ['password.request', [], 'Recuperar contraseña'],
    'restablecer' => ['password.reset', ['token' => 'x'], 'Restablecer contraseña'],
    'primer ingreso' => ['bienvenida', ['token' => 'x'], 'Cree su contraseña'],
]);

test('abre en modo claro y solo queda oscuro si la persona lo elige', function () {
    $this->seed(RolesYPermisosSeeder::class);

    $this->get(route('login'))->assertDontSee('class="dark"', escape: false)
        ->assertSee("if (elegido !== 'dark')", escape: false)
        ->assertSee('Modo oscuro');

    $this->actingAs(User::factory()->create()->assignRole(Rol::Registrador->value));

    $this->get(route('inicio'))->assertOk()->assertDontSee('class="dark"', escape: false)->assertSee('Modo oscuro');
    $this->get(route('settings.appearance'))->assertOk()->assertSee('Claro')->assertSee('Oscuro')->assertDontSee('Sistema');
});

test('todas las pantallas deciden el tema en el mismo lugar', function () {
    foreach (['app/sidebar', 'auth', 'historia'] as $diseno) {
        expect(file_get_contents(resource_path("views/components/layouts/{$diseno}.blade.php")))
            ->toContain("@include('partials.head')")
            ->not->toContain('class="dark"');
    }
});
