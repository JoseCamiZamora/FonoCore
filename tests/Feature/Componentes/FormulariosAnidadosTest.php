<?php

use App\Enums\Rol;
use App\Livewire\Registro\Empresas\FormularioEmpresa;
use App\Livewire\Registro\Ordenes\FormularioOrden;
use App\Livewire\Registro\Pacientes\FormularioPaciente;
use App\Models\Empresa;
use App\Models\Paciente;
use App\Models\User;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Dom\Element;
use Dom\HTMLDocument;
use Livewire\Livewire;

/*
| Un <form> dentro de otro no es HTML válido: el navegador cierra el de afuera en el primer </form> y el botón
| de guardar queda fuera, sin hacer nada. Y si la ventana de "Crear empresa" queda dentro del formulario de
| afuera, sus campos obligatorios (escondidos) bloquean el envío sin mostrar aviso. Las pruebas de Livewire
| llaman a los métodos directamente y no lo notan, así que se revisa el HTML con el analizador HTML5 de PHP,
| que sigue las mismas reglas que el navegador. (Ocurrió con SelectorEmpresa dentro del paciente y la orden.)
*/

beforeEach(fn () => $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]));

/**
 * Lo que el navegador deja dentro del formulario wire:submit="$accion": si tiene botón de enviar y qué campos.
 *
 * @return array{existe: bool, boton: bool, campos: list<string>}
 */
function formularioComoLoVeElNavegador(string $html, string $accion): array
{
    $documento = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
    $formulario = $documento->querySelector('form[wire\\:submit="'.$accion.'"]');

    if ($formulario === null) {
        return ['existe' => false, 'boton' => false, 'campos' => []];
    }

    return [
        'existe' => true,
        'boton' => $formulario->querySelector('button[type="submit"]') !== null,
        'campos' => array_values(array_map(
            fn (Element $campo) => (string) $campo->getAttribute('wire:model'),
            iterator_to_array($formulario->querySelectorAll('[wire\\:model]')),
        )),
    ];
}

function registradorParaFormularios(): User
{
    return User::factory()->create()->assignRole(Rol::Registrador->value);
}

it('deja el botón de guardar dentro de la ficha de un paciente con empresa, sin la ventana de empresa', function () {
    // El formulario de edición está en la pestaña Datos del perfil (decisión del 21 dic 2026).
    $html = Livewire::withQueryParams(['seccion' => 'datos'])
        ->actingAs(registradorParaFormularios())
        ->test(FormularioPaciente::class, ['paciente' => Paciente::factory()->deEmpresa()->create()])
        ->html();

    $formulario = formularioComoLoVeElNavegador($html, 'guardar');

    expect($html)->toContain('Crear y seleccionar')
        ->and($formulario['boton'])->toBeTrue()
        ->and($formulario['campos'])->toContain('form.direccion')
        ->not->toContain('form.razon_social');
});

it('deja el botón de crear dentro de la nueva orden de un empleado, sin la ventana de empresa', function () {
    $html = Livewire::actingAs(registradorParaFormularios())
        ->test(FormularioOrden::class, ['paciente' => Paciente::factory()->deEmpresa()->create()])
        ->html();

    $formulario = formularioComoLoVeElNavegador($html, 'guardar');

    expect($html)->toContain('Crear y seleccionar')
        ->and($formulario['boton'])->toBeTrue()
        ->and($formulario['campos'])->toContain('form.cargo')
        ->not->toContain('form.razon_social');
});

it('deja el botón de guardar dentro del formulario de empresa', function () {
    $html = Livewire::actingAs(registradorParaFormularios())
        ->test(FormularioEmpresa::class, ['empresa' => Empresa::factory()->create()])
        ->html();

    expect(formularioComoLoVeElNavegador($html, 'guardar')['boton'])->toBeTrue();
});

it('detecta un formulario anidado como lo hace el navegador', function () {
    $roto = formularioComoLoVeElNavegador('<form wire:submit="guardar"><input wire:model="a"><form></form><button type="submit">Guardar</button></form>', 'guardar');

    expect($roto['existe'])->toBeTrue()
        ->and($roto['boton'])->toBeFalse();
});
