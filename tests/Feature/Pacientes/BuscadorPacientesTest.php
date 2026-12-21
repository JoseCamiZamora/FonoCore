<?php

use App\Enums\Rol;
use App\Livewire\Registro\Pacientes\BuscadorPacientes;
use App\Models\Paciente;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Livewire;

/*
 * Buscador de pacientes de la barra superior (decisión del 21 dic 2026).
 */

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

function usuarioDelBuscador(Rol $rol = Rol::Registrador): User
{
    return User::factory()->create()->assignRole($rol->value);
}

it('busca por nombre sin importar las tildes', function () {
    $sofia = Paciente::factory()->create(['primer_nombre' => 'Sofía', 'primer_apellido' => 'Gómez']);
    Paciente::factory()->create(['primer_nombre' => 'Carlos', 'primer_apellido' => 'Pérez']);

    Livewire::actingAs(usuarioDelBuscador())
        ->test(BuscadorPacientes::class)
        ->set('texto', 'sofia gomez')
        ->assertSee('Sofía')
        ->assertSee(route('pacientes.editar', $sofia))
        ->assertDontSee('Carlos');
});

it('busca por documento con o sin puntos', function () {
    $paciente = Paciente::factory()->create(['numero_documento' => '1073412341']);

    Livewire::actingAs(usuarioDelBuscador(Rol::Profesional))
        ->test(BuscadorPacientes::class)
        ->set('texto', '1.073.412')
        ->assertSee(route('pacientes.editar', $paciente));
});

it('no busca con menos de 3 letras o 5 dígitos', function (string $texto) {
    Paciente::factory()->create(['primer_nombre' => 'Ana', 'numero_documento' => '1234567']);

    $prueba = Livewire::actingAs(usuarioDelBuscador())->test(BuscadorPacientes::class)->set('texto', $texto);

    expect($prueba->instance()->resultados)->toBeEmpty();
})->with(['dos letras' => ['an'], 'cuatro dígitos' => ['1234']]);

it('muestra como máximo los que dice la configuración y lleva a ver todos', function () {
    Paciente::factory()->count(10)->create(['primer_apellido' => 'Repetido']);

    $prueba = Livewire::actingAs(usuarioDelBuscador())->test(BuscadorPacientes::class)->set('texto', 'repetido');

    expect($prueba->instance()->resultados)->toHaveCount(8);
    $prueba->assertSee(route('pacientes.index', ['q' => 'repetido']));
});

it('Enter abre el perfil del primero', function () {
    $paciente = Paciente::factory()->create(['primer_nombre' => 'Única', 'primer_apellido' => 'Persona']);

    Livewire::actingAs(usuarioDelBuscador())
        ->test(BuscadorPacientes::class)
        ->set('texto', 'unica persona')
        ->call('abrirPrimero')
        ->assertRedirect(route('pacientes.editar', $paciente));
});

it('no busca para quien no ve pacientes', function () {
    Paciente::factory()->create(['primer_nombre' => 'Oculta']);

    $prueba = Livewire::actingAs(usuarioDelBuscador(Rol::SuperAdmin))->test(BuscadorPacientes::class)->set('texto', 'oculta');

    expect($prueba->instance()->resultados)->toBeEmpty();
    $prueba->call('abrirPrimero')->assertForbidden();
});

it('la barra superior sale solo para quien ve pacientes', function (Rol $rol, string $ruta, bool $ve) {
    $respuesta = $this->actingAs(usuarioDelBuscador($rol))->get(route($ruta));

    $ve ? $respuesta->assertSee('buscador-pacientes') : $respuesta->assertDontSee('buscador-pacientes');
})->with([
    'registrador' => [Rol::Registrador, 'inicio', true],
    'doctora' => [Rol::Profesional, 'inicio', true],
    'super admin' => [Rol::SuperAdmin, 'admin.inicio', false],
]);
