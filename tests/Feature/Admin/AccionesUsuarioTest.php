<?php

use App\Actions\Admin\Usuarios\ActualizarUsuario;
use App\Actions\Admin\Usuarios\CambiarEstadoUsuario;
use App\Actions\Admin\Usuarios\CrearUsuario;
use App\Actions\Admin\Usuarios\EnviarEnlaceBienvenida;
use App\Enums\Rol;
use App\Models\Empresa;
use App\Models\User;
use App\Notifications\BienvenidaUsuario;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Notification::fake();
});

function datosUsuario(array $cambios = []): array
{
    return array_merge([
        'name' => 'Nombre Apellido',
        'email' => 'persona@demo.local',
        'roles' => [Rol::Registrador->value],
        'empresa_id' => null,
    ], $cambios);
}

function erroresUsuario(callable $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

function superAdminActivo(): User
{
    return User::factory()->create()->assignRole(Rol::SuperAdmin->value);
}

describe('CrearUsuario', function () {
    it('crea el usuario con sus roles, una contraseña que nadie conoce y le envía el enlace de bienvenida', function () {
        $usuario = app(CrearUsuario::class)(datosUsuario([
            'name' => '  Nombre   Apellido ',
            'email' => ' Persona@Demo.LOCAL ',
            'roles' => [Rol::Profesional->value, Rol::SuperAdmin->value],
        ]));

        expect($usuario->refresh())
            ->name->toBe('Nombre Apellido')
            ->email->toBe('persona@demo.local')
            ->activo->toBeTrue()
            ->email_verified_at->toBeNull()
            ->and($usuario->getRoleNames()->sort()->values()->all())->toBe(['profesional', 'super_admin'])
            ->and(Hash::check('password', $usuario->password))->toBeFalse();

        Notification::assertSentTo($usuario, BienvenidaUsuario::class);
    });

    it('exige al menos un rol válido y un correo único', function () {
        User::factory()->create(['email' => 'persona@demo.local']);

        expect(erroresUsuario(fn () => app(CrearUsuario::class)(datosUsuario(['roles' => []]))))->toHaveKeys(['roles', 'email'])
            ->and(erroresUsuario(fn () => app(CrearUsuario::class)(datosUsuario(['email' => 'otra@demo.local', 'roles' => ['jefe']]))))->toHaveKey('roles.0');
    });

    it('exige empresa activa al rol Empresa y no lo deja combinar con otros roles', function () {
        $activa = Empresa::factory()->create();
        $inactiva = Empresa::factory()->inactiva()->create();
        $crear = fn (array $cambios) => erroresUsuario(fn () => app(CrearUsuario::class)(datosUsuario($cambios)));

        expect($crear(['roles' => ['empresa']]))->toHaveKey('empresa_id')
            ->and($crear(['roles' => ['empresa'], 'empresa_id' => $inactiva->id]))->toHaveKey('empresa_id')
            ->and($crear(['roles' => ['empresa', 'registrador'], 'empresa_id' => $activa->id]))->toHaveKey('roles')
            ->and($crear(['roles' => ['registrador'], 'empresa_id' => $activa->id]))->toHaveKey('empresa_id')
            ->and($crear(['roles' => ['empresa'], 'empresa_id' => $activa->id]))->toBe([]);
    });
});

describe('enlace de bienvenida', function () {
    it('lleva a crear la contraseña, que luego sirve para entrar', function () {
        $usuario = app(CrearUsuario::class)(datosUsuario());
        $enlace = null;
        Notification::assertSentTo($usuario, BienvenidaUsuario::class, function (BienvenidaUsuario $n) use (&$enlace) {
            $enlace = $n->token;

            return true;
        });

        $this->get(route('bienvenida', ['token' => $enlace, 'email' => $usuario->email]))->assertOk()->assertSee('Crea tu contraseña');

        Volt::test('auth.crear-contrasena', ['token' => $enlace])
            ->set('email', $usuario->email)
            ->set('password', 'Clave-Nueva-Segura-2026')
            ->set('password_confirmation', 'Clave-Nueva-Segura-2026')
            ->call('crearContrasena')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        expect(Hash::check('Clave-Nueva-Segura-2026', $usuario->refresh()->password))->toBeTrue()
            ->and($usuario->email_verified_at)->not->toBeNull();
    });

    it('rechaza un enlace inválido, vencido o de un usuario inactivo', function () {
        $usuario = User::factory()->create();
        $token = Password::broker('bienvenida')->createToken($usuario);
        $probar = fn (string $t) => Volt::test('auth.crear-contrasena', ['token' => $t])
            ->set('email', $usuario->email)
            ->set('password', 'Clave-Nueva-Segura-2026')
            ->set('password_confirmation', 'Clave-Nueva-Segura-2026')
            ->call('crearContrasena');

        $probar('token-falso')->assertHasErrors('email');

        $usuario->forceFill(['activo' => false])->save();
        $probar($token)->assertHasErrors('email');

        $usuario->forceFill(['activo' => true])->save();
        $this->travel((int) config('auth.passwords.bienvenida.expire') + 1)->minutes();
        $probar($token)->assertHasErrors('email');
    });

    it('no se envía a un usuario inactivo', function () {
        $inactivo = User::factory()->inactivo()->create();

        expect(app(EnviarEnlaceBienvenida::class)($inactivo))->toBeFalse();
        Notification::assertNothingSentTo($inactivo);
    });
});

describe('ActualizarUsuario', function () {
    it('cambia datos y roles, y quita la empresa al dejar de ser Empresa', function () {
        $empresa = Empresa::factory()->create();
        $usuario = User::factory()->create()->assignRole(Rol::Empresa->value);
        $usuario->forceFill(['empresa_id' => $empresa->id])->save();
        superAdminActivo();

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'roles' => ['registrador']]));

        expect($usuario->refresh()->empresa_id)->toBeNull()
            ->and($usuario->getRoleNames()->all())->toBe(['registrador']);
    });

    it('no deja quitar el rol al último Super admin activo', function () {
        $admin = superAdminActivo();
        User::factory()->inactivo()->create()->assignRole(Rol::SuperAdmin->value);

        expect(erroresUsuario(fn () => app(ActualizarUsuario::class)($admin, datosUsuario(['email' => $admin->email]))))
            ->toBe(['roles' => ['Debe quedar al menos un usuario activo que administre usuarios (Super admin).']]);

        superAdminActivo();
        expect(erroresUsuario(fn () => app(ActualizarUsuario::class)($admin, datosUsuario(['email' => $admin->email]))))->toBe([]);
    });

    it('deja en la auditoría la edición y el cambio de roles', function () {
        $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'name' => 'Nombre Nuevo', 'roles' => ['profesional']]));

        expect($usuario->audits()->pluck('event')->all())->toContain('updated');
    });
});

describe('CambiarEstadoUsuario', function () {
    it('desactiva y reactiva sin borrar', function () {
        $admin = superAdminActivo();
        $usuario = User::factory()->create();

        app(CambiarEstadoUsuario::class)($admin, $usuario, false);
        expect($usuario->refresh()->activo)->toBeFalse();

        app(CambiarEstadoUsuario::class)($admin, $usuario, true);
        expect($usuario->refresh()->activo)->toBeTrue();
    });

    it('no deja desactivarse a sí mismo ni desactivar al último Super admin', function () {
        $admin = superAdminActivo();
        $otroAdmin = superAdminActivo();

        expect(erroresUsuario(fn () => app(CambiarEstadoUsuario::class)($admin, $admin, false)))->toHaveKey('activo');

        app(CambiarEstadoUsuario::class)($admin, $otroAdmin, false);

        expect(erroresUsuario(fn () => app(CambiarEstadoUsuario::class)($otroAdmin->refresh(), $admin, false)))
            ->toBe(['activo' => ['Debe quedar al menos un usuario activo que administre usuarios (Super admin).']]);
    });
});
