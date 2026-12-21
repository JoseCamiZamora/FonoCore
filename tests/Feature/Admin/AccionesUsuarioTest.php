<?php

use App\Actions\Admin\Usuarios\ActualizarUsuario;
use App\Actions\Admin\Usuarios\CambiarEstadoUsuario;
use App\Actions\Admin\Usuarios\CrearUsuario;
use App\Enums\Rol;
use App\Models\Empresa;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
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
        'password' => 'Clave-Segura-2026',
        'password_confirmation' => 'Clave-Segura-2026',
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
    it('crea el usuario con sus roles y la contraseña que le pone el Super admin, sin enviar correo', function () {
        $usuario = app(CrearUsuario::class)(datosUsuario([
            'name' => '  Nombre   Apellido ',
            'email' => ' Persona@Demo.LOCAL ',
            'roles' => [Rol::Profesional->value, Rol::SuperAdmin->value],
        ]));

        expect($usuario->refresh())
            ->name->toBe('Nombre Apellido')
            ->email->toBe('persona@demo.local')
            ->activo->toBeTrue()
            ->email_verified_at->not->toBeNull()
            ->and($usuario->getRoleNames()->sort()->values()->all())->toBe(['profesional', 'super_admin'])
            ->and(Hash::check('Clave-Segura-2026', $usuario->password))->toBeTrue()
            ->and(json_encode($usuario->audits()->first()?->new_values))->not->toContain('Clave-Segura');

        Volt::test('auth.login')
            ->set('email', 'persona@demo.local')
            ->set('password', 'Clave-Segura-2026')
            ->call('login')
            ->assertHasNoErrors();
        $this->assertAuthenticatedAs($usuario);

        Notification::assertNothingSent();
    });

    it('muestra juntos los errores del correo y de la contraseña', function () {
        User::factory()->create(['email' => 'persona@demo.local']);

        expect(erroresUsuario(fn () => app(CrearUsuario::class)(datosUsuario(['email' => 'Persona@Demo.local', 'password_confirmation' => 'Otra-Clave-2026']))))
            ->toHaveKeys(['email', 'password']);
    });

    it('exige la contraseña con la política de siempre y su confirmación', function () {
        $crear = fn (array $cambios) => erroresUsuario(fn () => app(CrearUsuario::class)(datosUsuario($cambios)));

        expect($crear(['password' => '', 'password_confirmation' => '']))->toHaveKey('password')
            ->and($crear(['password' => 'corta', 'password_confirmation' => 'corta']))->toHaveKey('password')
            ->and($crear(['password' => 'Clave-Segura-2026', 'password_confirmation' => 'Otra-Clave-2026']))->toHaveKey('password')
            ->and(User::where('email', 'persona@demo.local')->exists())->toBeFalse();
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

    it('cambia la contraseña solo si el Super admin escribe una nueva', function () {
        $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);
        $anterior = $usuario->password;

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'password' => '', 'password_confirmation' => '']));
        expect($usuario->refresh()->password)->toBe($anterior);

        expect(erroresUsuario(fn () => app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'password' => 'corta', 'password_confirmation' => 'corta']))))
            ->toHaveKey('password');

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'password' => 'Clave-Nueva-2026!', 'password_confirmation' => 'Clave-Nueva-2026!']));
        expect(Hash::check('Clave-Nueva-2026!', $usuario->refresh()->password))->toBeTrue();
    });

    it('deja en la auditoría la edición y el cambio de roles', function () {
        $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'name' => 'Nombre Nuevo', 'roles' => ['profesional']]));

        expect($usuario->audits()->pluck('event')->all())->toContain('updated');
    });

    it('solo deja en la auditoría los roles que de verdad cambian', function () {
        $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);
        $antes = $usuario->audits()->where('event', 'like', 'rol\_%')->count();

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'name' => 'Otro Nombre']));
        expect($usuario->audits()->where('event', 'like', 'rol\_%')->count())->toBe($antes);

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'roles' => ['registrador', 'profesional']]));
        $nuevos = $usuario->audits()->where('event', 'like', 'rol\_%')->orderBy('id')->get()->slice($antes)->values();

        expect($nuevos->pluck('event')->all())->toBe(['rol_asignado'])
            ->and($nuevos->first()->new_values)->toBe(['roles' => ['profesional']])
            ->and($usuario->refresh()->getRoleNames()->sort()->values()->all())->toBe(['profesional', 'registrador']);
    });

    it('deja en la auditoría que el Super admin le cambió la contraseña', function () {
        $usuario = User::factory()->create()->assignRole(Rol::Registrador->value);

        app(ActualizarUsuario::class)($usuario, datosUsuario(['email' => $usuario->email, 'password' => 'Clave-Nueva-2026!', 'password_confirmation' => 'Clave-Nueva-2026!']));

        expect($usuario->audits()->where('event', User::EVENTO_CONTRASENA)->count())->toBe(1);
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
