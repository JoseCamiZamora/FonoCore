<?php

use App\Enums\Rol;
use App\Livewire\Admin\Usuarios\FormularioUsuario;
use App\Livewire\Admin\Usuarios\ListadoUsuarios;
use App\Models\Empresa;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Notification::fake();
});

function adminDeUsuarios(): User
{
    return User::factory()->create(['name' => 'Admin Principal'])->assignRole(Rol::SuperAdmin->value);
}

it('abre las pantallas de usuarios solo a quien los administra', function (Rol $rol, int $estado) {
    $usuario = User::factory()->create()->assignRole($rol->value);

    $this->actingAs($usuario)->get(route('admin.usuarios.index'))->assertStatus($estado);
    $this->actingAs($usuario)->get(route('admin.usuarios.crear'))->assertStatus($estado);
})->with([
    'super admin' => [Rol::SuperAdmin, 200],
    'registrador' => [Rol::Registrador, 403],
    'profesional' => [Rol::Profesional, 403],
    'empresa' => [Rol::Empresa, 403],
]);

it('deja entrar a una Doctora que también es Super admin a / y a /admin', function () {
    $doctoraAdmin = User::factory()->create()->assignRole(Rol::Profesional->value, Rol::SuperAdmin->value);

    $this->actingAs($doctoraAdmin)->get(route('inicio'))->assertOk();
    $this->actingAs($doctoraAdmin)->get(route('admin.usuarios.index'))->assertOk();
});

it('separa activos e inactivos y busca sin tildes', function () {
    $admin = adminDeUsuarios();
    User::factory()->create(['name' => 'José Pérez']);
    User::factory()->inactivo()->create(['name' => 'Usuario Retirado']);

    Livewire::actingAs($admin)
        ->test(ListadoUsuarios::class)
        ->assertSee('José Pérez')
        ->assertDontSee('Usuario Retirado')
        ->set('buscar', 'jose perez')
        ->assertSee('José Pérez')
        ->assertDontSee('Admin Principal')
        ->set('buscar', '')
        ->call('verEstado', 'inactivos')
        ->assertSee('Usuario Retirado')
        ->assertDontSee('José Pérez');
});

it('desactiva, reactiva y no ofrece desactivarse a sí mismo', function () {
    $admin = adminDeUsuarios();
    $otro = User::factory()->create(['name' => 'Otra Persona']);

    Livewire::actingAs($admin)
        ->test(ListadoUsuarios::class)
        ->call('cambiarEstado', $otro->id, false)
        ->assertSee('quedó inactivo')
        ->call('cambiarEstado', $admin->id, false)
        ->assertHasErrors('estado');

    expect($otro->refresh()->activo)->toBeFalse()
        ->and($admin->refresh()->activo)->toBeTrue();
});

it('crea un usuario con varios roles y la contraseña que escribe el Super admin, sin enviar correo', function () {
    Livewire::actingAs(adminDeUsuarios())
        ->test(FormularioUsuario::class)
        ->assertDontSee('enlace')
        ->set('form.name', 'Doctora Nueva')
        ->set('form.email', 'doctora.nueva@demo.local')
        ->set('form.roles', ['profesional', 'super_admin'])
        ->assertSee('complete sus datos profesionales')
        ->call('guardar')
        ->assertHasErrors('form.password')
        ->assertSet('form.password', '')
        ->set('form.password', 'Clave-Segura-2026')
        ->set('form.password_confirmation', 'Clave-Segura-2026')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.usuarios.index'));

    $usuario = User::where('email', 'doctora.nueva@demo.local')->sole();

    expect($usuario->getRoleNames()->sort()->values()->all())->toBe(['profesional', 'super_admin'])
        ->and(Hash::check('Clave-Segura-2026', $usuario->password))->toBeTrue();
    Notification::assertNothingSent();
});

it('al editar deja la contraseña igual si va vacía y la cambia si se escribe', function () {
    $admin = adminDeUsuarios();
    $otro = User::factory()->create()->assignRole(Rol::Registrador->value);
    $anterior = $otro->password;

    Livewire::actingAs($admin)
        ->test(FormularioUsuario::class, ['usuario' => $otro])
        ->assertSee('Déjela vacía para no cambiarla')
        ->call('guardar')
        ->assertHasNoErrors();

    expect($otro->refresh()->password)->toBe($anterior);

    Livewire::actingAs($admin)
        ->test(FormularioUsuario::class, ['usuario' => $otro])
        ->set('form.password', 'Clave-Nueva-2026!')
        ->set('form.password_confirmation', 'Clave-Nueva-2026!')
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Hash::check('Clave-Nueva-2026!', $otro->refresh()->password))->toBeTrue();
});

it('al marcar Empresa quita los demás roles y pide la empresa', function () {
    $empresa = Empresa::factory()->create();

    Livewire::actingAs(adminDeUsuarios())
        ->test(FormularioUsuario::class)
        ->set('form.name', 'Talento Humano')
        ->set('form.email', 'rrhh@empresa.demo')
        ->set('form.password', 'Clave-Segura-2026')
        ->set('form.password_confirmation', 'Clave-Segura-2026')
        ->set('form.roles', ['registrador', 'empresa'])
        ->assertSet('form.roles', ['empresa'])
        ->call('guardar')
        ->assertHasErrors('form.empresa_id')
        ->assertSet('form.password', '')
        ->set('form.empresa_id', $empresa->id)
        ->set('form.password', 'Clave-Segura-2026')
        ->set('form.password_confirmation', 'Clave-Segura-2026')
        ->call('guardar')
        ->assertHasNoErrors();

    expect(User::where('email', 'rrhh@empresa.demo')->sole()->empresa_id)->toBe($empresa->id);
});

it('al marcar otro rol después de Empresa quita Empresa y su empresa', function () {
    Livewire::actingAs(adminDeUsuarios())
        ->test(FormularioUsuario::class)
        ->set('form.roles', ['empresa'])
        ->set('form.empresa_id', Empresa::factory()->create()->id)
        ->set('form.roles', ['empresa', 'registrador'])
        ->assertSet('form.roles', ['registrador'])
        ->assertSet('form.empresa_id', null);
});

it('edita roles y muestra el error si dejaría el sistema sin administrador', function () {
    $admin = adminDeUsuarios();

    Livewire::actingAs($admin)
        ->test(FormularioUsuario::class, ['usuario' => $admin])
        ->assertSet('form.roles', ['super_admin'])
        ->set('form.roles', ['registrador'])
        ->call('guardar')
        ->assertHasErrors('form.roles');
});

it('muestra en el menú de Configuración solo lo que el usuario puede administrar', function () {
    $this->actingAs(adminDeUsuarios())->get(route('admin.inicio'))
        ->assertSee(route('admin.usuarios.index'))
        ->assertSee(route('admin.profesionales.index'))
        ->assertSee(route('admin.empresas.index'))
        ->assertSee(route('admin.catalogos.index'));

    $this->actingAs(User::factory()->create()->assignRole(Rol::Registrador->value))->get(route('inicio'))
        ->assertDontSee(route('admin.usuarios.index'))
        ->assertDontSee(route('admin.catalogos.index'));
});
