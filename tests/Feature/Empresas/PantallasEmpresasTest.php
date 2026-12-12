<?php

use App\Enums\Rol;
use App\Livewire\Registro\Empresas\FormularioEmpresa;
use App\Livewire\Registro\Empresas\ListadoEmpresas;
use App\Models\Empresa;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

function usuarioDeEmpresas(Rol $rol): User
{
    return User::factory()->create()->assignRole($rol->value);
}

describe('acceso a las rutas', function () {
    it('abre las pantallas de empresas según el rol y el área', function (Rol $rol, string $ruta, int $estado) {
        $empresa = Empresa::factory()->create();

        $this->actingAs(usuarioDeEmpresas($rol))
            ->get(route($ruta, str_ends_with($ruta, 'editar') ? $empresa : []))
            ->assertStatus($estado);
    })->with([
        'registrador: listado interno' => [Rol::Registrador, 'empresas.index', 200],
        'registrador: crear' => [Rol::Registrador, 'empresas.crear', 200],
        'registrador: editar' => [Rol::Registrador, 'empresas.editar', 200],
        'registrador: no entra a /admin/empresas' => [Rol::Registrador, 'admin.empresas.index', 403],
        'profesional: listado interno' => [Rol::Profesional, 'empresas.index', 200],
        'profesional: editar' => [Rol::Profesional, 'empresas.editar', 200],
        'super admin: /admin/empresas' => [Rol::SuperAdmin, 'admin.empresas.index', 200],
        'super admin: crear en admin' => [Rol::SuperAdmin, 'admin.empresas.crear', 200],
        'super admin: no entra al área interna' => [Rol::SuperAdmin, 'empresas.index', 403],
        'empresa: no entra' => [Rol::Empresa, 'empresas.index', 403],
        'empresa: tampoco en admin' => [Rol::Empresa, 'admin.empresas.index', 403],
    ]);

    it('no deja al registrador abrir una empresa inactiva, pero sí al super admin', function () {
        $inactiva = Empresa::factory()->inactiva()->create();

        $this->actingAs(usuarioDeEmpresas(Rol::Registrador))->get(route('empresas.editar', $inactiva))->assertForbidden();
        $this->actingAs(usuarioDeEmpresas(Rol::SuperAdmin))->get(route('admin.empresas.editar', $inactiva))->assertOk();
    });

    it('muestra Empresas en el menú solo a quien puede gestionarlas', function () {
        $this->actingAs(usuarioDeEmpresas(Rol::Registrador))->get(route('inicio'))
            ->assertSee(route('empresas.index'))
            ->assertDontSee(route('admin.empresas.index'));

        $this->actingAs(usuarioDeEmpresas(Rol::SuperAdmin))->get(route('admin.inicio'))
            ->assertSee(route('admin.empresas.index'));
    });
});

describe('listado', function () {
    it('muestra solo las activas y busca sin tildes o por NIT', function () {
        Empresa::factory()->create(['razon_social' => 'Construcciones Bogotá S.A.S.', 'nit' => '900123456']);
        Empresa::factory()->create(['razon_social' => 'Transportes del Valle Ltda.', 'nit' => '800987654']);
        Empresa::factory()->inactiva()->create(['razon_social' => 'Construcciones Viejas S.A.']);

        Livewire::actingAs(usuarioDeEmpresas(Rol::Registrador))
            ->test(ListadoEmpresas::class)
            ->assertSee('Construcciones Bogotá S.A.S.')
            ->assertSee('Transportes del Valle Ltda.')
            ->assertDontSee('Construcciones Viejas S.A.')
            ->set('buscar', 'bogota')
            ->assertSee('Construcciones Bogotá S.A.S.')
            ->assertDontSee('Transportes del Valle Ltda.')
            ->set('buscar', '800')
            ->assertSee('Transportes del Valle Ltda.')
            ->assertDontSee('Construcciones Bogotá S.A.S.');
    });

    it('no ofrece Desactivar al registrador ni le deja hacerlo por su cuenta', function () {
        $empresa = Empresa::factory()->create();

        Livewire::actingAs(usuarioDeEmpresas(Rol::Registrador))
            ->test(ListadoEmpresas::class)
            ->assertDontSee('Desactivar')
            ->call('desactivar', $empresa->id)
            ->assertForbidden();

        expect($empresa->refresh()->activo)->toBeTrue();
    });

    it('deja al super admin desactivar y deshacer', function () {
        $empresa = Empresa::factory()->create(['razon_social' => 'Empresa Que Se Va S.A.S.']);

        $pantalla = Livewire::actingAs(usuarioDeEmpresas(Rol::SuperAdmin))
            ->test(ListadoEmpresas::class)
            ->assertSee('Desactivar')
            ->call('desactivar', $empresa->id)
            ->assertSee('quedó inactiva');

        expect($empresa->refresh()->activo)->toBeFalse();

        $pantalla->call('deshacer')->assertDontSee('quedó inactiva');

        expect($empresa->refresh()->activo)->toBeTrue();
    });
});

describe('formulario', function () {
    it('crea la empresa, la audita con su autor y vuelve al listado de su área', function () {
        $registrador = usuarioDeEmpresas(Rol::Registrador);

        Livewire::actingAs($registrador)
            ->test(FormularioEmpresa::class)
            ->set('form.razon_social', 'Constructora Ejemplo S.A.S.')
            ->set('form.nit', '900.123.456')
            ->set('form.representante_legal', 'Nombre Apellido')
            ->set('form.telefono', '601 555 0101')
            ->set('form.direccion', 'Calle 1 # 2-3, Bogotá')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('empresas.index'));

        $empresa = Empresa::where('nit', '900123456')->sole();

        expect($empresa->audits()->where('event', 'created')->sole()->user_id)->toBe($registrador->id);
    });

    it('muestra los errores bajo cada campo', function () {
        Livewire::actingAs(usuarioDeEmpresas(Rol::Registrador))
            ->test(FormularioEmpresa::class)
            ->set('form.nit', '900123456-7')
            ->call('guardar')
            ->assertHasErrors(['form.razon_social', 'form.nit', 'form.representante_legal', 'form.telefono', 'form.direccion'])
            ->assertSee('sin dígito de verificación');
    });

    it('ante un NIT repetido ofrece abrir la empresa que ya existe', function () {
        $existente = Empresa::factory()->create(['razon_social' => 'Ya Registrada S.A.S.', 'nit' => '900123456']);

        Livewire::actingAs(usuarioDeEmpresas(Rol::Registrador))
            ->test(FormularioEmpresa::class)
            ->set('form.nit', '900123456')
            ->call('guardar')
            ->assertHasErrors(['form.nit' => 'unique'])
            ->assertSee('Ya Registrada S.A.S.')
            ->assertSee(route('empresas.editar', $existente));
    });

    it('si la del NIT repetido está inactiva, el registrador no la puede abrir', function () {
        Empresa::factory()->inactiva()->create(['nit' => '900123456']);

        Livewire::actingAs(usuarioDeEmpresas(Rol::Registrador))
            ->test(FormularioEmpresa::class)
            ->set('form.nit', '900123456')
            ->call('guardar')
            ->assertSee('que está inactiva')
            ->assertSee('Pida al Super admin que la reactive.');
    });

    it('edita una empresa existente', function () {
        $empresa = Empresa::factory()->create();

        Livewire::actingAs(usuarioDeEmpresas(Rol::Profesional))
            ->test(FormularioEmpresa::class, ['empresa' => $empresa])
            ->assertSet('form.nit', $empresa->nit)
            ->set('form.telefono', '300 000 0000')
            ->call('guardar')
            ->assertHasNoErrors();

        expect($empresa->refresh()->telefono)->toBe('300 000 0000');
    });

    it('no deja a la empresa (portal) crear empresas', function () {
        Livewire::actingAs(usuarioDeEmpresas(Rol::Empresa))
            ->test(FormularioEmpresa::class)
            ->assertForbidden();
    });
});

describe('inactivas (HC-F1-03)', function () {
    it('el super admin ve la pestaña Inactivas y reactiva', function () {
        $inactiva = Empresa::factory()->inactiva()->create(['razon_social' => 'Empresa Dormida S.A.S.']);

        Livewire::actingAs(usuarioDeEmpresas(Rol::SuperAdmin))
            ->test(ListadoEmpresas::class)
            ->assertDontSee('Empresa Dormida S.A.S.')
            ->call('verEstado', 'inactivas')
            ->assertSee('Empresa Dormida S.A.S.')
            ->call('reactivar', $inactiva->id)
            ->assertSee('quedó activa de nuevo');

        expect($inactiva->refresh()->activo)->toBeTrue();
    });

    it('el registrador no ve inactivas aunque las pida por la URL ni puede reactivar', function () {
        $inactiva = Empresa::factory()->inactiva()->create(['razon_social' => 'Empresa Dormida S.A.S.']);

        Livewire::withQueryParams(['estado' => 'inactivas'])
            ->actingAs(usuarioDeEmpresas(Rol::Registrador))
            ->test(ListadoEmpresas::class)
            ->assertSet('estado', 'activas')
            ->assertDontSee('Empresa Dormida S.A.S.')
            ->call('reactivar', $inactiva->id)
            ->assertForbidden();
    });
});
