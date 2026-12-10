<?php

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

const PREGUNTA_CONTRASENA = 'Contraseña (mínimo 12 caracteres, mayúsculas, minúsculas, números y símbolos)';

function crearSuperAdmin(string $correo, string $contrasena, ?string $confirmacion = null)
{
    return test()->artisan('fonocore:crear-super-admin')
        ->expectsQuestion('Nombre completo', 'Ana Pérez')
        ->expectsQuestion('Correo electrónico', $correo)
        ->expectsQuestion(PREGUNTA_CONTRASENA, $contrasena)
        ->expectsQuestion('Confirma la contraseña', $confirmacion ?? $contrasena);
}

it('crea un super admin verificado con la contraseña cifrada', function () {
    crearSuperAdmin('  Ana@Ejemplo.COM ', 'Clave-Segura-2026')
        ->expectsOutput('Super admin creado: ana@ejemplo.com')
        ->assertSuccessful();

    $usuario = User::where('email', 'ana@ejemplo.com')->sole();

    expect($usuario->hasRole(Rol::SuperAdmin->value))->toBeTrue()
        ->and($usuario->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Clave-Segura-2026', $usuario->password))->toBeTrue();
});

it('rechaza contraseñas débiles y no crea el usuario', function () {
    crearSuperAdmin('ana@ejemplo.com', 'corta')->assertFailed();

    expect(User::count())->toBe(0);
});

it('rechaza una confirmación distinta', function () {
    crearSuperAdmin('ana@ejemplo.com', 'Clave-Segura-2026', 'Clave-Segura-2027')->assertFailed();

    expect(User::count())->toBe(0);
});

it('no permite repetir un correo existente', function () {
    User::factory()->create(['email' => 'ana@ejemplo.com']);

    crearSuperAdmin('ana@ejemplo.com', 'Clave-Segura-2026')->assertFailed();

    expect(User::count())->toBe(1);
});
