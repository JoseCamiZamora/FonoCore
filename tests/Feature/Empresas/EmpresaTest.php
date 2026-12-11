<?php

use App\Enums\Rol;
use App\Models\Empresa;
use App\Models\User;
use App\Policies\EmpresaPolicy;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

describe('tabla empresas', function () {
    it('rechaza un NIT repetido en la base', function () {
        Empresa::factory()->create(['nit' => '900123456']);

        expect(fn () => Empresa::factory()->create(['nit' => '900123456']))->toThrow(QueryException::class);
    });

    it('rechaza en la base un NIT con algo distinto de dígitos', function () {
        expect(fn () => Empresa::factory()->create(['nit' => '900123456-7']))->toThrow(QueryException::class);
    });

    it('nace activa y no deja cambiar "activo" por asignación en bloque', function () {
        $empresa = Empresa::factory()->create();
        $empresa->fill(['activo' => false])->save();

        expect($empresa->refresh()->activo)->toBeTrue();
    });

    it('audita la creación y la edición con valor anterior y nuevo', function () {
        $empresa = Empresa::factory()->create(['telefono' => '601 111 1111']);
        $empresa->update(['telefono' => '601 222 2222']);

        $edicion = $empresa->audits()->where('event', 'updated')->sole();

        expect($empresa->audits()->where('event', 'created')->exists())->toBeTrue()
            ->and($edicion->old_values)->toBe(['telefono' => '601 111 1111'])
            ->and($edicion->new_values)->toBe(['telefono' => '601 222 2222']);
    });
});

describe('búsqueda', function () {
    beforeEach(function () {
        Empresa::factory()->create(['razon_social' => 'Construcciones Bogotá S.A.S.', 'nit' => '900123456']);
        Empresa::factory()->create(['razon_social' => 'Transportes del Valle Ltda.', 'nit' => '800987654']);
        Empresa::factory()->inactiva()->create(['razon_social' => 'Construcciones Viejas S.A.', 'nit' => '860000001']);
    });

    it('encuentra por razón social sin tildes ni mayúsculas', function () {
        expect(Empresa::buscar('bogota')->pluck('nit')->all())->toBe(['900123456']);
    });

    it('encuentra por el inicio del NIT, aunque lo escriban con puntos', function () {
        expect(Empresa::buscar('900.123')->pluck('nit')->all())->toBe(['900123456'])
            ->and(Empresa::buscar('123456')->count())->toBe(0);
    });

    it('trata los comodines como texto', function () {
        expect(Empresa::buscar('%')->count())->toBe(0);
    });

    it('deja fuera las inactivas solo cuando se pide', function () {
        expect(Empresa::buscar('construcciones')->count())->toBe(2)
            ->and(Empresa::activas()->buscar('construcciones')->pluck('nit')->all())->toBe(['900123456']);
    });
});

describe('EmpresaPolicy', function () {
    it('se resuelve sola por convención de nombres', function () {
        expect(Gate::getPolicyFor(Empresa::class))->toBeInstanceOf(EmpresaPolicy::class);
    });

    it('aplica la matriz de permisos por rol', function (Rol $rol, bool $gestiona, bool $inactivas) {
        $usuario = User::factory()->create()->assignRole($rol->value);
        $activa = Empresa::factory()->create();
        $inactiva = Empresa::factory()->inactiva()->create();

        expect($usuario->can('viewAny', Empresa::class))->toBe($gestiona)
            ->and($usuario->can('create', Empresa::class))->toBe($gestiona)
            ->and($usuario->can('update', $activa))->toBe($gestiona)
            ->and($usuario->can('update', $inactiva))->toBe($inactivas)
            ->and($usuario->can('cambiarEstado', $activa))->toBe($inactivas)
            ->and($usuario->can('delete', $activa))->toBeFalse();
    })->with([
        'super admin' => [Rol::SuperAdmin, true, true],
        'registrador' => [Rol::Registrador, true, false],
        'profesional' => [Rol::Profesional, true, false],
        'empresa' => [Rol::Empresa, false, false],
    ]);
});
