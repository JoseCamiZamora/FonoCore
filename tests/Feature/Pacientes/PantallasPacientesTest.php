<?php

use App\Enums\Rol;
use App\Enums\Zona;
use App\Livewire\Registro\Pacientes\BuscadorCatalogo;
use App\Livewire\Registro\Pacientes\FormularioPaciente;
use App\Livewire\Registro\Pacientes\ListadoPacientes;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\Cuoc;
use App\Models\Catalogos\CuocDenominacion;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\EstadoCivil;
use App\Models\Catalogos\Municipio;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Empresa;
use App\Models\Paciente;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\PacienteFactory;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Storage::fake((string) config('registro.disco_archivos'));
    Pais::firstOrCreate(['codigo' => (string) config('registro.pais_colombia')], ['nombre' => 'Colombia']);
    $this->cedula = PacienteFactory::tipoDocumento('CC');
});

function usuarioDePacientes(Rol $rol = Rol::Registrador): User
{
    return User::factory()->create()->assignRole($rol->value);
}

describe('acceso', function () {
    it('abre las pantallas de pacientes según el rol', function (Rol $rol, string $ruta, int $estado) {
        $paciente = Paciente::factory()->create();

        $this->actingAs(usuarioDePacientes($rol))
            ->get(route($ruta, $ruta === 'pacientes.editar' ? $paciente : []))
            ->assertStatus($estado);
    })->with([
        'registrador: listado' => [Rol::Registrador, 'pacientes.index', 200],
        'registrador: registrar' => [Rol::Registrador, 'pacientes.registrar', 200],
        'registrador: ficha' => [Rol::Registrador, 'pacientes.editar', 200],
        'profesional: listado' => [Rol::Profesional, 'pacientes.index', 200],
        'profesional: registrar' => [Rol::Profesional, 'pacientes.registrar', 200],
        'profesional: ficha' => [Rol::Profesional, 'pacientes.editar', 200],
        'super admin: no ve pacientes' => [Rol::SuperAdmin, 'pacientes.index', 403],
        'super admin: tampoco la ficha' => [Rol::SuperAdmin, 'pacientes.editar', 403],
        'empresa: no ve pacientes' => [Rol::Empresa, 'pacientes.index', 403],
        'empresa: tampoco la ficha' => [Rol::Empresa, 'pacientes.editar', 403],
    ]);

    it('muestra Pacientes en el menú solo a quien puede verlos', function () {
        $this->actingAs(usuarioDePacientes(Rol::Registrador))->get(route('inicio'))->assertSee(route('pacientes.index'));
        $this->actingAs(usuarioDePacientes(Rol::SuperAdmin))->get(route('admin.inicio'))->assertDontSee(route('pacientes.index'));
    });
});

describe('listado', function () {
    it('busca por nombre sin tildes o por documento', function () {
        Paciente::factory()->create(['primer_nombre' => 'Andrés', 'primer_apellido' => 'Gómez', 'numero_documento' => '1010101010']);
        Paciente::factory()->create(['primer_nombre' => 'Lucía', 'primer_apellido' => 'Martínez', 'numero_documento' => '52525252']);

        Livewire::actingAs(usuarioDePacientes())
            ->test(ListadoPacientes::class)
            ->assertSee('Andrés')
            ->assertSee('Lucía')
            ->set('buscar', 'andres gomez')
            ->assertSee('Andrés')
            ->assertDontSee('Lucía')
            ->set('buscar', '5252')
            ->assertSee('Lucía')
            ->assertDontSee('Andrés');
    });

    it('marca los registros incompletos y muestra Independiente o la empresa', function () {
        $empresa = Empresa::factory()->create(['razon_social' => 'Textiles del Norte S.A.S.']);
        Paciente::factory()->deEmpresa($empresa)->create(['primer_nombre' => 'Conempresa']);
        $incompleto = Paciente::factory()->create(['primer_nombre' => 'Sinfoto']);
        $incompleto->forceFill(['foto_ruta' => null, 'registro_completo' => false])->save();

        Livewire::actingAs(usuarioDePacientes())
            ->test(ListadoPacientes::class)
            ->assertSee('Textiles del Norte S.A.S.')
            ->assertSee('Independiente')
            ->assertSee('Incompleto');
    });
});

describe('búsqueda previa por documento', function () {
    it('abre la ficha del paciente si el documento ya existe, en vez de crear otro', function () {
        $existente = Paciente::factory()->create(['tipo_documento_id' => $this->cedula->id, 'numero_documento' => '1032456789']);

        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->assertSet('paso', 'documento')
            ->set('form.tipo_documento_id', $this->cedula->id)
            ->set('form.numero_documento', '1.032.456.789')
            ->call('buscarDocumento')
            ->assertRedirect(route('pacientes.editar', $existente));

        expect(Paciente::count())->toBe(1);
    });

    it('pasa al formulario si el documento no existe, con el número limpio', function () {
        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.tipo_documento_id', $this->cedula->id)
            ->set('form.numero_documento', '79.000.111')
            ->call('buscarDocumento')
            ->assertSet('paso', 'datos')
            ->assertSet('form.numero_documento', '79000111')
            ->assertSee('El documento 79000111 no está registrado');
    });

    it('encuentra la cédula aunque la escriban con guion y espacios', function () {
        $existente = Paciente::factory()->create(['tipo_documento_id' => $this->cedula->id, 'numero_documento' => '1099888777']);

        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.tipo_documento_id', $this->cedula->id)
            ->set('form.numero_documento', ' 1.099-888 777 ')
            ->call('buscarDocumento')
            ->assertRedirect(route('pacientes.editar', $existente));
    });

    it('avisa si el mismo número ya está con otro tipo de documento, sin impedir el registro', function () {
        $tarjeta = PacienteFactory::tipoDocumento('TI');
        $existente = Paciente::factory()->create(['tipo_documento_id' => $tarjeta->id, 'numero_documento' => '1099888777', 'primer_nombre' => 'Mismonumero']);

        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.tipo_documento_id', $this->cedula->id)
            ->set('form.numero_documento', '1099888777')
            ->call('buscarDocumento')
            ->assertSet('paso', 'datos')
            ->assertSee('Ya hay un paciente con el número 1099888777')
            ->assertSee('Mismonumero')
            ->assertSee(route('pacientes.editar', $existente))
            ->call('cambiarDocumento')
            ->assertSet('mismoNumeroId', null);
    });

    it('no permite saltarse la búsqueda cambiando el paso desde el navegador', function () {
        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('paso', 'datos');
    })->throws(CannotUpdateLockedPropertyException::class);
});

describe('formulario', function () {
    it('registra un paciente completo con foto y pasa a su firma', function () {
        $sexo = Sexo::firstOrCreate(['codigo' => 'H'], ['nombre' => 'Hombre']);
        $eps = Eps::create(['codigo' => 'EPS-1', 'nombre' => 'EPS Uno']);
        $municipio = PacienteFactory::municipio();

        $prueba = Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.tipo_documento_id', $this->cedula->id)
            ->set('form.numero_documento', '79000111')
            ->call('buscarDocumento')
            ->set('foto', UploadedFile::fake()->image('foto.jpg', 1200, 900))
            ->set('form.primer_nombre', 'Carlos')
            ->set('form.primer_apellido', 'Rojas')
            ->set('form.sexo_id', $sexo->id)
            ->set('form.fecha_nacimiento', '1985-03-15')
            ->set('form.municipio_id', $municipio->id)
            ->set('form.direccion', 'Calle 1 # 2-3')
            ->set('form.zona', Zona::Rural->value)
            ->set('form.telefono', '3001234567')
            ->set('form.eps_id', $eps->id)
            ->set('form.es_independiente', true)
            ->call('guardar')
            ->assertHasNoErrors();

        $paciente = Paciente::sole();
        $prueba->assertRedirect(route('pacientes.firma', $paciente));

        expect($paciente->nombre_completo)->toBe('Carlos Rojas')
            ->and($paciente->registro_completo)->toBeTrue()
            ->and($paciente->zona)->toBe(Zona::Rural)
            ->and($paciente->foto_ruta)->not->toBeNull();
    });

    it('muestra bajo cada campo lo que falta, incluida la foto', function () {
        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.tipo_documento_id', $this->cedula->id)
            ->set('form.numero_documento', '79000111')
            ->call('buscarDocumento')
            ->call('guardar')
            ->assertHasErrors(['foto', 'form.primer_nombre', 'form.sexo_id', 'form.fecha_nacimiento', 'form.municipio_id', 'form.eps_id', 'form.empresa_id'])
            ->assertSee('Elija la empresa actual o marque Independiente.');

        expect(Paciente::count())->toBe(0);
    });

    it('calcula la edad en el servidor al escribir la fecha de nacimiento', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00'));

        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.numero_documento', '1')
            ->call('buscarDocumento')
            ->set('form.fecha_nacimiento', '2008-12-11')
            ->assertSee('18 años')
            ->set('form.fecha_nacimiento', '2008-12-12')
            ->assertSee('17 años')
            ->set('form.fecha_nacimiento', '2030-01-01')
            ->assertDontSee('Edad:');
    });

    it('pide la nacionalidad solo con un documento que no es colombiano', function () {
        $pasaporte = PacienteFactory::tipoDocumento('PA');

        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.numero_documento', '79000111')
            ->call('buscarDocumento')
            ->assertDontSee('Nacionalidad')
            ->set('form.tipo_documento_id', $pasaporte->id)
            ->assertSee('Nacionalidad');
    });

    it('al marcar Independiente quita la empresa elegida', function () {
        $empresa = Empresa::factory()->create();

        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.numero_documento', '79000111')
            ->call('buscarDocumento')
            ->set('form.empresa_id', $empresa->id)
            ->set('form.es_independiente', true)
            ->assertSet('form.empresa_id', null);
    });

    it('muestra la carga del certificado solo con la discapacidad marcada', function () {
        Livewire::actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class)
            ->set('form.numero_documento', '79000111')
            ->call('buscarDocumento')
            ->assertDontSee('Certificado de discapacidad')
            ->set('form.tiene_discapacidad', true)
            ->assertSee('Certificado de discapacidad');
    });

    it('edita un paciente, conserva la foto y muestra que se guardó', function () {
        $paciente = Paciente::factory()->create(['direccion' => 'Vieja 1']);
        $foto = $paciente->foto_ruta;

        Livewire::actingAs(usuarioDePacientes(Rol::Profesional))
            ->test(FormularioPaciente::class, ['paciente' => $paciente])
            ->assertSet('paso', 'datos')
            ->assertSet('form.direccion', 'Vieja 1')
            ->set('form.direccion', 'Nueva 2')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'datos']));

        expect($paciente->fresh())->direccion->toBe('Nueva 2')->foto_ruta->toBe($foto);
    });

    it('deja volver a «Sin dato» en los campos opcionales', function () {
        $arl = Arl::firstOrCreate(['codigo' => 'ARL-PRUEBA'], ['nombre' => 'ARL de prueba']);
        $estadoCivil = EstadoCivil::firstOrCreate(['codigo' => 'soltero-prueba'], ['nombre' => 'Soltero de prueba']);
        $paciente = Paciente::factory()->create(['arl_id' => $arl->id, 'estado_civil_id' => $estadoCivil->id]);

        Livewire::withQueryParams(['seccion' => 'datos'])
            ->actingAs(usuarioDePacientes())
            ->test(FormularioPaciente::class, ['paciente' => $paciente])
            ->assertSee('Sin ARL')
            ->assertDontSeeHtml('class="placeholder">Sin ARL')
            ->set('form.arl_id', '')
            ->set('form.estado_civil_id', '')
            ->call('guardar')
            ->assertHasNoErrors();

        expect($paciente->fresh())->arl_id->toBeNull()->estado_civil_id->toBeNull();
    });

    it('no deja guardar a quien no gestiona pacientes', function () {
        $paciente = Paciente::factory()->create();

        Livewire::actingAs(usuarioDePacientes(Rol::SuperAdmin))
            ->test(FormularioPaciente::class, ['paciente' => $paciente])
            ->assertForbidden();
    });
});

describe('buscadores de ciudad y ocupación', function () {
    it('busca municipios activos sin tildes y muestra el departamento', function () {
        $bogota = PacienteFactory::municipio();
        Municipio::create(['codigo' => '05001', 'nombre' => 'Medellín', 'departamento_id' => $bogota->departamento_id, 'activo' => false]);

        Livewire::actingAs(usuarioDePacientes())
            ->test(BuscadorCatalogo::class, ['catalogo' => 'municipios', 'etiqueta' => 'Ciudad'])
            ->set('buscar', 'bogota')
            ->assertSee('Bogotá, D.C.')
            ->call('elegir', $bogota->id)
            ->assertSet('valor', $bogota->id)
            ->set('valor', null)
            ->set('buscar', 'medellin')
            ->assertDontSee('Medellín');
    });

    it('busca la ocupación por denominación y guarda la ocupación CUOC de 5 dígitos', function () {
        $ocupacion = Cuoc::create(['codigo' => '83441', 'nombre' => 'Operadores de montacargas']);
        CuocDenominacion::create(['codigo' => '83441.001', 'nombre' => 'Operario de montacargas', 'cuoc_id' => $ocupacion->id]);

        Livewire::actingAs(usuarioDePacientes())
            ->test(BuscadorCatalogo::class, ['catalogo' => 'ocupaciones', 'etiqueta' => 'Ocupación'])
            ->set('buscar', 'montacargas')
            ->assertSee('Operario de montacargas')
            ->assertSee('Ocupación 83441')
            ->call('elegir', $ocupacion->id)
            ->assertSet('valor', $ocupacion->id)
            ->assertSee('Operadores de montacargas');
    });

    it('no deja elegir una opción inactiva', function () {
        $inactivo = Municipio::create(['codigo' => '05001', 'nombre' => 'Medellín', 'departamento_id' => PacienteFactory::municipio()->departamento_id, 'activo' => false]);

        Livewire::actingAs(usuarioDePacientes())
            ->test(BuscadorCatalogo::class, ['catalogo' => 'municipios', 'etiqueta' => 'Ciudad'])
            ->call('elegir', $inactivo->id)
            ->assertNotFound();
    });
});
