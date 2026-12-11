<?php

use App\Enums\Rol;
use App\Livewire\Registro\Empresas\SelectorEmpresa;
use App\Models\Empresa;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Livewire\Attributes\Modelable;
use Livewire\Component;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

function registradorDelSelector(): User
{
    return User::factory()->create()->assignRole(Rol::Registrador->value);
}

it('busca solo entre las activas y desde dos letras', function () {
    Empresa::factory()->create(['razon_social' => 'Logística Andina S.A.S.']);
    Empresa::factory()->inactiva()->create(['razon_social' => 'Logística Cerrada S.A.']);

    Livewire::actingAs(registradorDelSelector())
        ->test(SelectorEmpresa::class)
        ->set('buscar', 'l')
        ->assertDontSee('Logística Andina S.A.S.')
        ->set('buscar', 'logistica')
        ->assertSee('Logística Andina S.A.S.')
        ->assertDontSee('Logística Cerrada S.A.');
});

it('elige una empresa activa, pero no una inactiva', function () {
    $activa = Empresa::factory()->create();
    $inactiva = Empresa::factory()->inactiva()->create();

    Livewire::actingAs(registradorDelSelector())
        ->test(SelectorEmpresa::class)
        ->call('elegir', $activa->id)
        ->assertSet('empresaId', $activa->id)
        ->assertSee($activa->razon_social)
        ->call('elegir', $inactiva->id)
        ->assertNotFound();
});

it('sigue mostrando una empresa ya elegida que hoy está inactiva', function () {
    $inactiva = Empresa::factory()->inactiva()->create(['razon_social' => 'Antigua Empresa S.A.']);

    Livewire::actingAs(registradorDelSelector())
        ->test(SelectorEmpresa::class, ['empresaId' => $inactiva->id])
        ->assertSee('Antigua Empresa S.A.')
        ->assertSee('Inactiva');
});

it('abre la ventana con lo que se buscó: texto a razón social, dígitos al NIT', function () {
    Livewire::actingAs(registradorDelSelector())
        ->test(SelectorEmpresa::class)
        ->set('buscar', 'Logística Nueva')
        ->call('abrirCrear')
        ->assertSet('mostrarCrear', true)
        ->assertSet('form.razon_social', 'Logística Nueva')
        ->set('buscar', '901.234')
        ->call('abrirCrear')
        ->assertSet('form.nit', '901234')
        ->assertSet('form.razon_social', '');
});

it('crea la empresa en la ventana, la deja seleccionada y cierra la ventana', function () {
    Livewire::actingAs(registradorDelSelector())
        ->test(SelectorEmpresa::class)
        ->call('abrirCrear')
        ->set('form.razon_social', 'Logística Nueva S.A.S.')
        ->set('form.nit', '901234567')
        ->set('form.representante_legal', 'Nombre Apellido')
        ->set('form.telefono', '601 555 0199')
        ->set('form.direccion', 'Calle 1 # 2-3, Bogotá')
        ->call('crear')
        ->assertHasNoErrors()
        ->assertSet('empresaId', Empresa::where('nit', '901234567')->sole()->id)
        ->assertSet('mostrarCrear', false);
});

it('deja la ventana abierta con los errores si algo falta', function () {
    Livewire::actingAs(registradorDelSelector())
        ->test(SelectorEmpresa::class)
        ->call('abrirCrear')
        ->call('crear')
        ->assertHasErrors(['form.nit', 'form.razon_social'])
        ->assertSet('mostrarCrear', true)
        ->assertSet('empresaId', null);

    expect(Empresa::count())->toBe(0);
});

it('se monta en un formulario padre enlazado por wire:model (#[Modelable])', function () {
    $padre = new class extends Component
    {
        public ?int $empresaId = null;

        public function render(): string
        {
            return <<<'BLADE'
                <div>
                    <livewire:registro.empresas.selector-empresa wire:model="empresaId" etiqueta="Empresa actual" />
                </div>
                BLADE;
        }
    };

    Livewire::actingAs(registradorDelSelector())
        ->test($padre)
        ->assertSee('Empresa actual')
        ->assertSee('Crear empresa');

    expect((new ReflectionProperty(SelectorEmpresa::class, 'empresaId'))->getAttributes(Modelable::class))->not->toBeEmpty();
});

it('no se puede usar sin permiso de empresas', function () {
    Livewire::actingAs(User::factory()->create()->assignRole(Rol::Empresa->value))
        ->test(SelectorEmpresa::class)
        ->assertForbidden();
});
