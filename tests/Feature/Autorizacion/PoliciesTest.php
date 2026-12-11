<?php

use App\Enums\Permiso;
use App\Enums\Rol;
use App\Models\Catalogos\Catalogo;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\Eps;
use App\Models\User;
use App\Policies\AuditoriaPolicy;
use App\Policies\CatalogoPolicy;
use App\Policies\UserPolicy;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

function usuarioConRol(Rol $rol): User
{
    return User::factory()->create()->assignRole($rol->value);
}

describe('registro de Policies', function () {
    it('tiene una Policy para cada modelo de app/Models', function () {
        $sinPolicy = collect(File::allFiles(app_path('Models')))
            ->map(fn (SplFileInfo $archivo) => 'App\\Models\\'.Str::of($archivo->getRelativePathname())
                ->replaceLast('.php', '')
                ->replace(DIRECTORY_SEPARATOR, '\\'))
            ->filter(fn (string $clase) => ! (new ReflectionClass($clase))->isAbstract())
            ->reject(fn (string $clase) => Gate::getPolicyFor($clase) !== null)
            ->values()
            ->all();

        expect($sinPolicy)->toBe([]);
    });

    it('resuelve la Policy correcta para usuarios, catálogos y auditoría', function () {
        expect(Gate::getPolicyFor(User::class))->toBeInstanceOf(UserPolicy::class)
            ->and(Gate::getPolicyFor(Cie10::class))->toBeInstanceOf(CatalogoPolicy::class)
            ->and(Gate::getPolicyFor(Enfasis::class))->toBeInstanceOf(CatalogoPolicy::class)
            ->and(Gate::getPolicyFor(Audit::class))->toBeInstanceOf(AuditoriaPolicy::class);
    });

    it('no concede todo al super admin con un atajo global (Gate::before)', function () {
        Gate::define('prueba.sin-atajo', fn () => false);

        expect(usuarioConRol(Rol::SuperAdmin)->can('prueba.sin-atajo'))->toBeFalse()
            ->and(usuarioConRol(Rol::SuperAdmin)->can(Permiso::VerHistoriaClinica->value))->toBeFalse();
    });
});

describe('UserPolicy', function () {
    it('deja administrar usuarios solo al super admin', function (Rol $rol, bool $puede) {
        $usuario = usuarioConRol($rol);
        $otro = User::factory()->create();

        expect($usuario->can('viewAny', User::class))->toBe($puede)
            ->and($usuario->can('view', $otro))->toBe($puede)
            ->and($usuario->can('create', User::class))->toBe($puede)
            ->and($usuario->can('update', $otro))->toBe($puede);
    })->with([
        'super admin' => [Rol::SuperAdmin, true],
        'registrador' => [Rol::Registrador, false],
        'profesional' => [Rol::Profesional, false],
        'empresa' => [Rol::Empresa, false],
    ]);

    it('no deja borrar usuarios a nadie, ni a sí mismo', function (Rol $rol) {
        $usuario = usuarioConRol($rol);
        $otro = User::factory()->create();

        expect($usuario->can('delete', $otro))->toBeFalse()
            ->and($usuario->can('delete', $usuario))->toBeFalse()
            ->and($usuario->can('forceDelete', $otro))->toBeFalse();
    })->with(Rol::cases());

    it('ya no ofrece "Eliminar cuenta" en los ajustes', function () {
        $this->actingAs(usuarioConRol(Rol::Profesional))
            ->get(route('settings.profile'))
            ->assertOk()
            ->assertDontSee('Eliminar cuenta');
    });
});

describe('CatalogoPolicy', function () {
    it('deja consultar catálogos al área interna y al super admin, no a la empresa', function (Rol $rol, bool $puede) {
        $usuario = usuarioConRol($rol);
        $eps = Eps::create(['codigo' => 'XPRUEBA', 'nombre' => 'EPS de prueba']);

        expect($usuario->can('viewAny', Eps::class))->toBe($puede)
            ->and($usuario->can('view', $eps))->toBe($puede);
    })->with([
        'super admin' => [Rol::SuperAdmin, true],
        'registrador' => [Rol::Registrador, true],
        'profesional' => [Rol::Profesional, true],
        'empresa' => [Rol::Empresa, false],
    ]);

    it('deja crear y editar catálogos internos y activar o desactivar cualquiera solo al super admin', function (Rol $rol, bool $puede) {
        $usuario = usuarioConRol($rol);
        $enfasis = Enfasis::create(['codigo' => 'xprueba', 'nombre' => 'Énfasis de prueba']);
        $eps = Eps::create(['codigo' => 'XPRUEBA', 'nombre' => 'EPS de prueba']);

        expect($usuario->can('create', Enfasis::class))->toBe($puede)
            ->and($usuario->can('update', $enfasis))->toBe($puede)
            ->and($usuario->can('cambiarEstado', $enfasis))->toBe($puede)
            ->and($usuario->can('cambiarEstado', $eps))->toBe($puede)
            ->and($usuario->can('update', $eps))->toBeFalse();
    })->with([
        'super admin' => [Rol::SuperAdmin, true],
        'registrador' => [Rol::Registrador, false],
        'profesional' => [Rol::Profesional, false],
        'empresa' => [Rol::Empresa, false],
    ]);

    it('no deja borrar códigos de catálogo a nadie: se inactivan', function (Rol $rol) {
        $eps = Eps::create(['codigo' => 'XPRUEBA', 'nombre' => 'EPS de prueba']);

        expect(usuarioConRol($rol)->can('delete', $eps))->toBeFalse();
    })->with(Rol::cases());
});

describe('AuditoriaPolicy', function () {
    it('deja consultar la auditoría solo al super admin', function (Rol $rol, bool $puede) {
        $usuario = usuarioConRol($rol);
        $registro = $usuario->audits()->firstOrFail();

        expect($usuario->can('viewAny', Audit::class))->toBe($puede)
            ->and($usuario->can('view', $registro))->toBe($puede);
    })->with([
        'super admin' => [Rol::SuperAdmin, true],
        'registrador' => [Rol::Registrador, false],
        'profesional' => [Rol::Profesional, false],
        'empresa' => [Rol::Empresa, false],
    ]);

    it('no deja a nadie crear, editar ni borrar registros de auditoría', function (Rol $rol) {
        $usuario = usuarioConRol($rol);
        $registro = $usuario->audits()->firstOrFail();

        expect($usuario->can('create', Audit::class))->toBeFalse()
            ->and($usuario->can('update', $registro))->toBeFalse()
            ->and($usuario->can('delete', $registro))->toBeFalse();
    })->with(Rol::cases());
});

arch('las Policies terminan en "Policy" y no conocen los roles')
    ->expect('App\\Policies')
    ->toHaveSuffix('Policy')
    ->not->toUse(Rol::class);

arch('las pantallas y Acciones autorizan por permiso, nunca por rol')
    ->expect(['App\\Livewire', 'App\\Actions', 'App\\Http'])
    ->not->toUse(Rol::class);

describe('reglas de arquitectura', function () {
    it('no pregunta por el nombre del rol en código, rutas ni vistas', function () {
        $patron = '/\b(hasRole|hasAnyRole|hasAllRoles|hasExactRoles)\s*\(|[\'"]role:|@role\b|@hasrole\b/i';

        $infractores = collect([app_path(), base_path('routes'), resource_path('views')])
            ->flatMap(fn (string $carpeta) => File::allFiles($carpeta))
            ->filter(fn (SplFileInfo $archivo) => preg_match($patron, (string) file_get_contents($archivo->getPathname())) === 1)
            ->map(fn (SplFileInfo $archivo) => Str::after($archivo->getPathname(), base_path().DIRECTORY_SEPARATOR))
            ->values()
            ->all();

        expect($infractores)->toBe([]);
    });

    it('registra la Policy de catálogos sobre la clase base', function () {
        expect(Gate::policies())->toHaveKey(Catalogo::class, CatalogoPolicy::class);
    });
});
