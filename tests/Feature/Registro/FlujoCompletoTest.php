<?php

use App\Enums\EstadoExamen;
use App\Enums\Firmante;
use App\Enums\Rol;
use App\Enums\Zona;
use App\Livewire\Registro\Consentimientos\ConsentimientoOrden;
use App\Livewire\Registro\Empresas\SelectorEmpresa;
use App\Livewire\Registro\Ordenes\FormularioOrden;
use App\Livewire\Registro\Pacientes\FormularioPaciente;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\Turno;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Factories\PacienteFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TextosLegalesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Flujo completo de F1 (HC-F1-08): empresa → paciente con foto → orden con Tamiz y Voz → consentimiento.
| Cada paso sigue con lo que dejó el anterior y comprueba que la pantalla a la que redirige abre. Las reglas
| de cada pantalla se prueban en su propia carpeta; aquí solo se comprueba que encajan.
*/

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class, TextosLegalesSeeder::class]);
    Storage::fake((string) config('registro.disco_archivos'));
    CarbonImmutable::setTestNow('2026-12-14 08:00:00');

    Pais::firstOrCreate(['codigo' => (string) config('registro.pais_colombia')], ['nombre' => 'Colombia']);
    $this->registrador = User::factory()->create(['name' => 'Persona de Registro'])->assignRole(Rol::Registrador->value);
    $this->actingAs($this->registrador);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Datos del paciente que no cambian entre los casos. */
function llenarPacienteDelFlujo(Testable $pantalla, string $fechaNacimiento): Testable
{
    return $pantalla
        ->set('foto', UploadedFile::fake()->image('foto.jpg', 1200, 900))
        ->set('form.primer_nombre', 'Ana')
        ->set('form.primer_apellido', 'Ríos')
        ->set('form.sexo_id', Sexo::firstOrCreate(['codigo' => 'M'], ['nombre' => 'Mujer'])->id)
        ->set('form.fecha_nacimiento', $fechaNacimiento)
        ->set('form.municipio_id', PacienteFactory::municipio()->id)
        ->set('form.direccion', 'Calle 1 # 2-3')
        ->set('form.zona', Zona::Urbana->value)
        ->set('form.telefono', '3001234567')
        ->set('form.eps_id', Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->valueOrFail('id'));
}

function llenarOrdenDelFlujo(Testable $pantalla): Testable
{
    return $pantalla
        ->set('form.examenes', [(string) OrdenFactory::tipoExamen('tamiz')->id, (string) OrdenFactory::tipoExamen('voz')->id])
        ->set('form.tipo_evaluacion_id', TipoEvaluacion::where('codigo', 'periodico')->value('id'))
        ->set('form.cargo', 'Operaria de telares')
        ->set('form.turno_id', Turno::activos()->value('id'))
        ->set('form.rango_salarial_id', RangoSalarial::activos()->value('id'))
        ->set('form.fuente_exposicion_id', FuenteExposicion::activos()->value('id'));
}

function firmaDelFlujo(): string
{
    $imagen = imagecreatetruecolor(600, 200);
    imagesavealpha($imagen, true);
    imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 255, 255, 255, 127));
    imagesetthickness($imagen, 3);
    imageline($imagen, 40, 150, 500, 50, imagecolorallocate($imagen, 20, 30, 40));
    ob_start();
    imagepng($imagen);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

function firmarOrdenDelFlujo(Orden $orden): void
{
    $ruta = route('pacientes.ordenes.consentimiento', ['paciente' => $orden->paciente_id, 'orden' => $orden]);
    test()->get($ruta)->assertOk()->assertSee('Registrar firma');

    Livewire::test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
        ->set('aceptados.consentimiento_examen', true)
        ->set('aceptados.autorizacion_datos', true)
        ->call('registrar', firmaDelFlujo())
        ->assertHasNoErrors()
        ->assertRedirect($ruta);
}

it('registra empresa, paciente, orden con Tamiz y Voz y consentimiento, de principio a fin', function () {
    // 1. El documento no existe: se sigue con el formulario.
    $this->get(route('pacientes.registrar'))->assertOk();
    $registro = Livewire::test(FormularioPaciente::class)
        ->set('form.tipo_documento_id', PacienteFactory::tipoDocumento('CC')->id)
        ->set('form.numero_documento', '52.000.111')
        ->call('buscarDocumento')
        ->assertSet('paso', 'datos');

    // 2. La empresa tampoco existe: se crea en la ventana, sin salir del formulario.
    $empresaId = Livewire::test(SelectorEmpresa::class)
        ->set('buscar', 'Textiles Nuevos')
        ->call('abrirCrear')
        ->set('form.razon_social', 'Textiles Nuevos S.A.S.')
        ->set('form.nit', '901234567')
        ->set('form.representante_legal', 'Nombre Apellido')
        ->set('form.telefono', '601 555 0199')
        ->set('form.direccion', 'Calle 1 # 2-3, Bogotá')
        ->call('crear')
        ->assertHasNoErrors()
        ->get('empresaId');

    // 3. Paciente con foto y esa empresa.
    llenarPacienteDelFlujo($registro, '1990-05-14')
        ->set('form.empresa_id', $empresaId)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertRedirect(route('pacientes.firma', $paciente = Paciente::sole()));

    $this->get(route('pacientes.editar', $paciente))->assertOk()->assertSee(route('pacientes.ordenes.crear', $paciente));
    $this->get(route('archivos.paciente.foto', $paciente))->assertOk();

    // 4. La orden propone esa empresa como convenio y lleva los dos exámenes.
    $this->get(route('pacientes.ordenes.crear', $paciente))->assertOk();
    $pantallaOrden = Livewire::test(FormularioOrden::class, ['paciente' => $paciente])
        ->assertSet('form.empresa_convenio_id', $empresaId);

    llenarOrdenDelFlujo($pantallaOrden)->call('guardar')->assertHasNoErrors();

    $orden = Orden::sole();
    $pantallaOrden->assertRedirect(route('pacientes.ordenes.consentimiento', ['paciente' => $paciente, 'orden' => $orden]));

    // 5. Consentimiento firmado por el paciente.
    firmarOrdenDelFlujo($orden);

    $orden->refresh();
    $firmados = $orden->consentimientos;

    expect($paciente->registro_completo)->toBeTrue()
        ->and($orden->empresa_convenio_id)->toBe(Empresa::sole()->id)
        ->and($orden->examenes->map->estado->all())->toBe([EstadoExamen::Asignado, EstadoExamen::Asignado])
        ->and($firmados)->toHaveCount(2)
        ->and($firmados->first()->firmante)->toBe(Firmante::Paciente)
        ->and($firmados->first()->registrado_por)->toBe($this->registrador->id);

    // 6. La ficha muestra la orden firmada, también a la Doctora.
    $ficha = route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes']);
    $this->get($ficha)->assertOk()->assertSee($orden->numero)->assertSee('Firmado 14/12/2026');

    $doctora = User::factory()->create()->assignRole(Rol::Profesional->value);
    $this->actingAs($doctora)->get($ficha)->assertOk()->assertSee('Firmado 14/12/2026');

    // 7. Cada paso quedó en la auditoría, a nombre de quien lo hizo.
    foreach ([Empresa::sole(), $paciente, $orden, $orden->examenes->first(), $firmados->first()] as $registro) {
        expect($registro->audits()->where('event', 'created')->where('user_id', $this->registrador->id)->exists())
            ->toBeTrue($registro::class.' sin auditoría');
    }
});

it('con un menor de edad, pide el acompañante en la orden y es quien firma', function () {
    $menor = Paciente::factory()->create(['fecha_nacimiento' => '2010-03-01']);

    llenarOrdenDelFlujo(Livewire::test(FormularioOrden::class, ['paciente' => $menor]))
        ->call('guardar')
        ->assertHasErrors(['form.acompanante_nombre'])
        ->set('form.acompanante_nombre', 'Elena Ríos')
        ->set('form.acompanante_documento', '52000222')
        ->set('form.acompanante_parentesco', 'Madre')
        ->set('form.acompanante_telefono', '3007654321')
        ->call('guardar')
        ->assertHasNoErrors();

    firmarOrdenDelFlujo($orden = Orden::sole());

    $firma = $orden->consentimientos()->first();
    expect($firma->firmante)->toBe(Firmante::Acompanante)
        ->and($firma->firmante_nombre)->toBe('Elena Ríos')
        ->and($firma->firmante_documento)->toBe('52000222');
});

it('a un paciente importado le completa el registro y después le crea la orden', function () {
    $empresa = Empresa::factory()->create();
    $importado = new Paciente([
        'tipo_documento_id' => PacienteFactory::tipoDocumento('CC')->id, 'numero_documento' => '52000333',
        'primer_nombre' => 'Ana', 'primer_apellido' => 'Ríos', 'empresa_id' => $empresa->id, 'es_independiente' => false,
    ]);
    $importado->registro_completo = false;
    $importado->save();

    Livewire::test(FormularioOrden::class, ['paciente' => $importado])->assertRedirect(route('pacientes.editar', $importado));

    // Al buscar su documento en recepción se abre la ficha que ya existe.
    Livewire::test(FormularioPaciente::class)
        ->set('form.tipo_documento_id', $importado->tipo_documento_id)
        ->set('form.numero_documento', '52000333')
        ->call('buscarDocumento')
        ->assertRedirect(route('pacientes.editar', $importado));

    llenarPacienteDelFlujo(Livewire::test(FormularioPaciente::class, ['paciente' => $importado]), '1990-05-14')
        ->call('guardar')
        ->assertHasNoErrors();

    $importado->refresh();
    expect($importado->registro_completo)->toBeTrue();

    llenarOrdenDelFlujo(Livewire::test(FormularioOrden::class, ['paciente' => $importado]))
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Orden::sole()->empresa_convenio_id)->toBe($empresa->id);
});
