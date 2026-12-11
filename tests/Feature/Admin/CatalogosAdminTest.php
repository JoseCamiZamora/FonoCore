<?php

use App\Actions\Admin\Catalogos\CambiarEstadoCatalogo;
use App\Actions\Admin\Catalogos\GuardarCatalogoInterno;
use App\Enums\CatalogoAdministrable;
use App\Enums\CatalogoImportable;
use App\Enums\Rol;
use App\Livewire\Admin\Catalogos\GestionCatalogos;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\EstadoCivil;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoExamen;
use App\Models\User;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
});

function adminDeCatalogos(): User
{
    return User::factory()->create()->assignRole(Rol::SuperAdmin->value);
}

describe('registro de catálogos administrables', function () {
    it('clasifica cada catálogo como interno u oficial y cubre todos los importables', function () {
        expect(CatalogoAdministrable::TiposExamen->esOficial())->toBeFalse()
            ->and(CatalogoAdministrable::Municipios->esOficial())->toBeTrue()
            ->and(collect(CatalogoAdministrable::oficiales())->map->value->sort()->values()->all())
            ->toBe(collect(CatalogoImportable::cases())->map->value->sort()->values()->all());
    });
});

describe('GuardarCatalogoInterno', function () {
    it('crea una opción con código fijo y no deja cambiar el código al editar', function () {
        $opcion = app(GuardarCatalogoInterno::class)(CatalogoAdministrable::EstadosCiviles, null, ['codigo' => ' Union_Marital ', 'nombre' => 'Unión marital', 'orden' => 9]);
        app(GuardarCatalogoInterno::class)(CatalogoAdministrable::EstadosCiviles, $opcion, ['codigo' => 'otro', 'nombre' => 'Unión marital de hecho', 'orden' => 9]);

        expect($opcion->refresh())
            ->codigo->toBe('union_marital')
            ->nombre->toBe('Unión marital de hecho');
    });

    it('valida código único y con formato, y los campos extra del catálogo', function () {
        $guardar = fn (CatalogoAdministrable $c, array $d) => (function () use ($c, $d) {
            try {
                app(GuardarCatalogoInterno::class)($c, null, $d);
            } catch (ValidationException $e) {
                return array_keys($e->errors());
            }

            return [];
        })();

        expect($guardar(CatalogoAdministrable::EstadosCiviles, ['codigo' => 'casado', 'nombre' => 'Otro', 'orden' => 0]))->toBe(['codigo'])
            ->and($guardar(CatalogoAdministrable::EstadosCiviles, ['codigo' => 'con espacio', 'nombre' => 'X', 'orden' => 0]))->toBe(['codigo'])
            ->and($guardar(CatalogoAdministrable::TiposExamen, ['codigo' => 'nuevo', 'nombre' => 'Nuevo examen', 'orden' => 0]))->toBe(['especialidad']);
    });

    it('no edita catálogos oficiales', function () {
        app(GuardarCatalogoInterno::class)(CatalogoAdministrable::Sexos, null, ['codigo' => 'x', 'nombre' => 'x']);
    })->throws(InvalidArgumentException::class);
});

describe('desactivar', function () {
    it('saca la opción de los selectores sin borrarla ni cambiar lo que ya la usa', function () {
        $casado = EstadoCivil::where('codigo', 'casado')->sole();

        app(CambiarEstadoCatalogo::class)($casado, false);

        expect(EstadoCivil::activos()->where('codigo', 'casado')->exists())->toBeFalse()
            ->and(EstadoCivil::find($casado->id)?->nombre)->toBe($casado->nombre)
            ->and($casado->audits()->where('event', 'updated')->sole()->new_values)->toBe(['activo' => false]);
    });

    it('no deja desactivar la opción del sistema "No recuerda" de las EPS', function () {
        $noRecuerda = Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->sole();

        expect(adminDeCatalogos()->can('cambiarEstado', $noRecuerda))->toBeFalse();
    });
});

describe('pantalla', function () {
    it('solo la abre quien administra catálogos', function (Rol $rol, int $estado) {
        $this->actingAs(User::factory()->create()->assignRole($rol->value))
            ->get(route('admin.catalogos.index'))
            ->assertStatus($estado);
    })->with([
        'super admin' => [Rol::SuperAdmin, 200],
        'registrador' => [Rol::Registrador, 403],
        'profesional' => [Rol::Profesional, 403],
    ]);

    it('crea y edita opciones de un catálogo interno', function () {
        Livewire::actingAs(adminDeCatalogos())
            ->test(GestionCatalogos::class)
            ->call('elegir', 'tipos-examen')
            ->assertSee('Audiometría Ocupacional Tamiz')
            ->call('nueva')
            ->assertSet('mostrarFormulario', true)
            ->set('codigo', 'espirometria')
            ->set('nombre', 'Espirometría')
            ->call('guardar')
            ->assertHasErrors('extras.especialidad')
            ->set('extras.especialidad', 'Neumología')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('mostrarFormulario', false)
            ->assertSee('Espirometría');

        expect(TipoExamen::where('codigo', 'espirometria')->sole()->especialidad)->toBe('Neumología');
    });

    it('en un catálogo oficial solo ofrece activar o desactivar', function () {
        Sexo::create(['codigo' => 'H', 'nombre' => 'Hombre']);

        Livewire::actingAs(adminDeCatalogos())
            ->test(GestionCatalogos::class)
            ->call('elegir', 'sexos')
            ->assertSee('Hombre')
            ->assertDontSeeHtml('wire:click="nueva"')
            ->assertSee('Desactivar')
            ->call('nueva')
            ->assertForbidden();
    });

    it('oculta lo inactivo hasta marcar "Mostrar inactivos"', function () {
        EstadoCivil::where('codigo', 'viudo')->sole()->forceFill(['activo' => false])->save();
        $nombre = EstadoCivil::where('codigo', 'viudo')->sole()->nombre;

        Livewire::actingAs(adminDeCatalogos())
            ->test(GestionCatalogos::class)
            ->assertDontSee($nombre)
            ->set('inactivos', true)
            ->assertSee($nombre)
            ->assertSee('Reactivar');
    });
});
