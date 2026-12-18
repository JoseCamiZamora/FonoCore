<?php

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

it('toda respuesta impide mostrarse en marcos ajenos y que el navegador adivine el tipo', function (string $ruta, ?Rol $rol) {
    if ($rol !== null) {
        $this->actingAs(User::factory()->create()->assignRole($rol->value));
    }

    $this->get($ruta)
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
})->with([
    'ingreso' => ['/login', null],
    'inicio interno' => ['/', Rol::Profesional],
    'administración' => ['/admin', Rol::SuperAdmin],
    'portal' => ['/portal', Rol::Empresa],
    'acceso denegado' => ['/admin', Rol::Registrador],
]);

it('con HTTPS exige al navegador volver siempre por HTTPS; sin HTTPS no lo dice', function () {
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
});
