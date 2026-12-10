<?php

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Livewire\Volt\Volt;

/*
| La interfaz y los mensajes del framework se muestran en español (CLAUDE.md §1).
*/

it('muestra en español las pantallas de autenticación', function (string $ruta, string $texto) {
    $this->get(route($ruta))
        ->assertOk()
        ->assertSee($texto)
        ->assertDontSee('Log in')
        ->assertDontSee('Forgot your password?')
        ->assertDontSee('Laravel Starter Kit');
})->with([
    'login' => ['login', 'Iniciar sesión'],
    'recuperar contraseña' => ['password.request', 'Enviar enlace'],
]);

it('muestra en español las pantallas de ajustes de la cuenta', function (string $ruta, string $texto) {
    $this->seed(RolesYPermisosSeeder::class);
    $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);

    $this->actingAs($usuario)->get(route($ruta))
        ->assertOk()
        ->assertSee('Ajustes')
        ->assertSee($texto)
        ->assertDontSee('Manage your profile and account settings');
})->with([
    'perfil' => ['settings.profile', 'Actualiza tu nombre y tu correo electrónico'],
    'contraseña' => ['settings.password', 'Cambiar contraseña'],
    'apariencia' => ['settings.appearance', 'Apariencia'],
]);

it('responde en español cuando las credenciales no son correctas', function () {
    $usuario = User::factory()->create();

    Volt::test('auth.login')
        ->set('email', $usuario->email)
        ->set('password', 'clave-equivocada')
        ->call('login')
        ->assertHasErrors(['email' => 'El correo o la contraseña no son correctos.']);
});

it('traduce los mensajes de validación y los nombres de campo', function () {
    Volt::test('auth.login')
        ->set('email', '')
        ->set('password', '')
        ->call('login')
        ->assertHasErrors([
            'email' => 'El campo correo electrónico es obligatorio.',
            'password' => 'El campo contraseña es obligatorio.',
        ]);
});

it('explica en español las reglas de la política de contraseñas', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);

    $this->actingAs($usuario);

    Volt::test('settings.password')
        ->set('current_password', 'password')
        ->set('password', 'corta')
        ->set('password_confirmation', 'corta')
        ->call('updatePassword')
        ->assertHasErrors(['password' => 'El campo contraseña debe tener al menos 12 caracteres.']);
});

it('muestra en español la página de acceso denegado', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $empresa = User::factory()->create()->assignRole(Rol::Empresa->value);

    $this->actingAs($empresa)->get(route('admin.inicio'))
        ->assertForbidden()
        ->assertSee('No tienes permiso para entrar a esta sección.')
        ->assertDontSee('User does not have the right permissions.');
});

it('envía en español el correo para restablecer la contraseña', function () {
    $usuario = User::factory()->create();

    $correo = (new ResetPassword('token-de-prueba'))->toMail($usuario);

    expect($correo->subject)->toBe('Restablecer la contraseña')
        ->and($correo->actionText)->toBe('Restablecer contraseña')
        ->and($correo->introLines[0])->toBe('Recibes este correo porque se pidió restablecer la contraseña de tu cuenta.');
});

it('envía en español el correo para verificar el correo electrónico', function () {
    $correo = (new VerifyEmail)->toMail(User::factory()->unverified()->create());

    expect($correo->subject)->toBe('Verifica tu correo electrónico')
        ->and($correo->actionText)->toBe('Verificar correo electrónico')
        ->and($correo->introLines[0])->toBe('Haz clic en el botón para verificar tu correo electrónico.');
});

it('traduce todos los mensajes del framework (detecta claves nuevas al actualizar Laravel)', function (string $archivo) {
    $plano = function (array $mensajes, string $prefijo = '') use (&$plano): array {
        $claves = [];
        foreach ($mensajes as $clave => $valor) {
            $claves = [...$claves, ...(is_array($valor) ? $plano($valor, "{$prefijo}{$clave}.") : ["{$prefijo}{$clave}"])];
        }

        return $claves;
    };

    $ingles = $plano(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$archivo}.php"));
    $espanol = $plano(require lang_path("es/{$archivo}.php"));

    // "custom.attribute-name.rule-name" es solo el ejemplo del archivo en inglés.
    expect(array_values(array_diff($ingles, $espanol, ['custom.attribute-name.rule-name'])))->toBe([]);
})->with(['validation', 'auth', 'passwords', 'pagination']);
