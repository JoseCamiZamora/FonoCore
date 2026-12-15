<?php

use App\Actions\Admin\Equipos\GuardarEquipo;
use App\Enums\Permiso;
use App\Enums\Rol;
use App\Livewire\Admin\Equipos\GestionEquipos;
use App\Models\Equipo;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* HC-F3-03: audiómetros con su calibración, en /admin/equipos. */

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00');
    $this->admin = User::factory()->create()->assignRole(Rol::SuperAdmin->value);
});

it('crea y actualiza un audiómetro con su calibración', function () {
    $equipo = app(GuardarEquipo::class)(null, ['nombre' => ' Audiómetro 1 ', 'serie' => 'A-1', 'calibrado_en' => '2026-02-10', 'vence_en' => '2027-02-10']);

    expect($equipo->fresh()->only('nombre', 'serie', 'activo'))->toBe(['nombre' => 'Audiómetro 1', 'serie' => 'A-1', 'activo' => true])
        ->and($equipo->calibracionVencida())->toBeFalse()
        ->and($equipo->calibracionVencida(now()->toImmutable()->setDate(2027, 2, 10)))->toBeFalse()
        ->and($equipo->calibracionVencida(now()->toImmutable()->setDate(2027, 2, 11)))->toBeTrue();

    app(GuardarEquipo::class)($equipo, ['nombre' => 'Audiómetro 1', 'serie' => 'A-1', 'calibrado_en' => '2026-12-01', 'vence_en' => '2027-12-01']);
    expect($equipo->fresh()->vence_en->format('Y-m-d'))->toBe('2027-12-01');
});

it('valida la serie única y las fechas', function (array $datos, string $campo) {
    Equipo::create(['nombre' => 'Otro', 'serie' => 'A-1', 'calibrado_en' => '2026-01-01', 'vence_en' => '2027-01-01']);

    try {
        app(GuardarEquipo::class)(null, [...['nombre' => 'Nuevo', 'serie' => 'B-1', 'calibrado_en' => '2026-02-10', 'vence_en' => '2027-02-10'], ...$datos]);
        $this->fail('Guardó datos inválidos.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($campo);
    }
})->with([
    'serie repetida' => [['serie' => 'A-1'], 'serie'],
    'calibración futura' => [['calibrado_en' => '2026-12-20'], 'calibrado_en'],
    'vence antes de calibrar' => [['vence_en' => '2026-01-01'], 'vence_en'],
    'sin nombre' => [['nombre' => '  '], 'nombre'],
]);

it('no se borra, y la base no deja vencer antes de calibrar', function () {
    $equipo = Equipo::create(['nombre' => 'A', 'serie' => 'A-1', 'calibrado_en' => '2026-01-01', 'vence_en' => '2027-01-01']);

    expect(fn () => $equipo->delete())->toThrow(LogicException::class)
        ->and(fn () => Equipo::create(['nombre' => 'B', 'serie' => 'B-1', 'calibrado_en' => '2026-01-01', 'vence_en' => '2026-01-01']))
        ->toThrow(QueryException::class);
});

it('la pantalla crea, edita y desactiva; el inactivo sigue en la lista para quien puede reactivarlo', function () {
    $this->actingAs($this->admin);

    $pantalla = Livewire::test(GestionEquipos::class)
        ->call('nuevo')
        ->set(['nombre' => 'Audiómetro 1', 'serie' => 'A-1', 'calibrado_en' => '2025-09-30', 'vence_en' => '2026-09-30'])
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertSee('Calibración vencida');

    $equipo = Equipo::sole();
    $pantalla->assertSet('equipoId', $equipo->id)
        ->call('cambiarEstado', false)
        ->assertSee('Inactivo')
        ->assertSee('Reactivar equipo');

    expect($equipo->fresh()->activo)->toBeFalse();
});

it('solo entra quien administra equipos; desactivar exige además gestionar inactivos', function () {
    $doctora = User::factory()->create()->assignRole(Rol::Profesional->value);
    $this->actingAs($doctora)->get(route('admin.equipos.index'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.equipos.index'))->assertOk()->assertSee('Equipos');

    $equipo = Equipo::create(['nombre' => 'A', 'serie' => 'A-1', 'calibrado_en' => '2026-01-01', 'vence_en' => '2027-01-01']);
    $soloEquipos = User::factory()->create()->givePermissionTo(Permiso::GestionarEquipos->value);

    expect($soloEquipos->can('update', $equipo))->toBeTrue()
        ->and($soloEquipos->can('cambiarEstado', $equipo))->toBeFalse()
        ->and($this->admin->can('cambiarEstado', $equipo))->toBeTrue()
        ->and($doctora->can('viewAny', Equipo::class))->toBeFalse();
});
