<?php

use App\Actions\Pacientes\ActualizarPaciente;
use App\Enums\Rol;
use App\Enums\Zona;
use App\Livewire\Registro\Pacientes\FormularioPaciente;
use App\Livewire\Registro\Pacientes\ImportarPacientes;
use App\Livewire\Registro\Pacientes\ListadoPacientes;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Empresa;
use App\Models\ImportacionPacientes;
use App\Models\Paciente;
use App\Models\User;
use App\Support\Pacientes\ColumnasImportacion;
use Database\Factories\PacienteFactory;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Storage::fake((string) config('registro.disco_archivos'));
    Pais::firstOrCreate(['codigo' => (string) config('registro.pais_colombia')], ['nombre' => 'Colombia']);
    PacienteFactory::tipoDocumento('CC')->forceFill(['nombre' => 'Cédula de ciudadanía'])->save();
});

function usuarioDeImportacion(Rol $rol = Rol::Registrador): User
{
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : []);

    return $usuario->assignRole($rol->value);
}

/** @param  list<list<mixed>>  $filas  sin encabezados */
function excelParaPantalla(array $filas): UploadedFile
{
    $libro = new Spreadsheet;
    $libro->getActiveSheet()->fromArray(array_map(fn (array $c) => ColumnasImportacion::encabezado($c), ColumnasImportacion::COLUMNAS), null, 'A1');
    $libro->getActiveSheet()->fromArray($filas, null, 'A2', true);
    $ruta = tempnam(sys_get_temp_dir(), 'pan').'.xlsx';
    IOFactory::createWriter($libro, 'Xlsx')->save($ruta);

    return UploadedFile::fake()->createWithContent('empleados.xlsx', (string) file_get_contents($ruta));
}

describe('acceso', function () {
    it('deja importar a quien registra pacientes', function (Rol $rol, int $estado) {
        $usuario = usuarioDeImportacion($rol);

        $this->actingAs($usuario)->get(route('pacientes.importar'))->assertStatus($estado);
        $this->actingAs($usuario)->get(route('pacientes.importar.plantilla'))->assertStatus($estado);
    })->with([
        'registrador' => [Rol::Registrador, 200],
        'doctora' => [Rol::Profesional, 200],
        'super admin' => [Rol::SuperAdmin, 403],
        'empresa' => [Rol::Empresa, 403],
    ]);

    it('el reporte de rechazos solo lo descarga quien hizo la importación', function () {
        $duena = usuarioDeImportacion();
        $importacion = ImportacionPacientes::create(['empresa_id' => Empresa::factory()->create()->id, 'usuario_id' => $duena->id, 'nombre_archivo' => 'x.xlsx']);
        $importacion->forceFill(['rechazos' => [['fila' => 2, 'documento' => 'CC 1', 'motivos' => ['Falta el primer apellido.']]]])->save();

        $this->actingAs($duena)->get(route('pacientes.importaciones.rechazos', $importacion))->assertOk();
        $this->actingAs(usuarioDeImportacion())->get(route('pacientes.importaciones.rechazos', $importacion))->assertForbidden();
    });
});

describe('importar', function () {
    it('importa el archivo y muestra el resumen con las filas rechazadas', function () {
        $empresa = Empresa::factory()->create();

        Livewire::actingAs(usuarioDeImportacion())
            ->test(ImportarPacientes::class)
            ->set('empresaId', $empresa->id)
            ->set('archivo', excelParaPantalla([
                ['Cédula de ciudadanía', '1032456789', 'María', null, 'Pérez'],
                ['Cédula de ciudadanía', '52987654', 'Ana'],
            ]))
            ->call('importar')
            ->assertHasNoErrors()
            ->assertSee('Resultado de «empleados.xlsx»')
            ->assertSee('creados (registro incompleto)')
            ->assertSee('Filas rechazadas')
            ->assertSee('Descargar rechazos');

        expect(Paciente::sole()->empresa_id)->toBe($empresa->id)
            ->and(ImportacionPacientes::sole())->creados->toBe(1)->rechazados->toBe(1);
    });

    it('pide la empresa y el archivo', function () {
        Livewire::actingAs(usuarioDeImportacion())
            ->test(ImportarPacientes::class)
            ->call('importar')
            ->assertHasErrors(['empresaId', 'archivo']);
    });

    it('al volver muestra la última importación del usuario', function () {
        $usuario = usuarioDeImportacion();
        ImportacionPacientes::create(['empresa_id' => Empresa::factory()->create()->id, 'usuario_id' => $usuario->id, 'nombre_archivo' => 'anterior.xlsx']);

        Livewire::actingAs($usuario)
            ->test(ImportarPacientes::class)
            ->assertSee('Importando «anterior.xlsx»')
            ->assertSee('esta pantalla se actualiza sola');

        Livewire::actingAs(usuarioDeImportacion())
            ->test(ImportarPacientes::class)
            ->assertDontSee('anterior.xlsx');
    });
});

describe('registros incompletos', function () {
    it('el listado filtra los registros incompletos y ofrece importar', function () {
        $completo = Paciente::factory()->create(['primer_nombre' => 'Completa']);
        $incompleto = Paciente::factory()->create(['primer_nombre' => 'Importada']);
        $incompleto->forceFill(['registro_completo' => false, 'foto_ruta' => null])->save();

        Livewire::actingAs(usuarioDeImportacion())
            ->test(ListadoPacientes::class)
            ->assertSee('Importar desde Excel')
            ->assertSee('Solo registros incompletos (1)')
            ->assertSee('Completa')
            ->set('incompletos', true)
            ->assertSee('Importada')
            ->assertDontSee('Completa');
    });

    it('la ficha dice qué falta para completar el registro', function () {
        $paciente = Paciente::factory()->create();
        $paciente->forceFill(['registro_completo' => false, 'foto_ruta' => null, 'eps_id' => null])->save();

        Livewire::withQueryParams(['seccion' => 'datos'])
            ->actingAs(usuarioDeImportacion())
            ->test(FormularioPaciente::class, ['paciente' => $paciente])
            ->assertSee('Registro incompleto')
            ->assertSee('Falta: foto, EPS.');
    });

    it('completar el registro exige la foto y los obligatorios, y entonces queda completo', function () {
        $paciente = Paciente::create([
            'tipo_documento_id' => PacienteFactory::tipoDocumento('CC')->id,
            'numero_documento' => '1032456789',
            'primer_nombre' => 'María',
            'primer_apellido' => 'Pérez',
            'empresa_id' => Empresa::factory()->create()->id,
        ]);

        $datos = [
            'tipo_documento_id' => $paciente->tipo_documento_id,
            'numero_documento' => '1032456789',
            'primer_nombre' => 'María',
            'primer_apellido' => 'Pérez',
            'empresa_id' => $paciente->empresa_id,
        ];

        $errores = rescue(fn () => app(ActualizarPaciente::class)($paciente, $datos, null) && [], fn (ValidationException $e) => $e->errors(), false);

        expect($errores)->toHaveKeys(['foto', 'sexo_id', 'fecha_nacimiento', 'municipio_id', 'eps_id']);

        app(ActualizarPaciente::class)($paciente, $datos + [
            'sexo_id' => Sexo::firstOrCreate(['codigo' => 'M'], ['nombre' => 'Mujer'])->id,
            'fecha_nacimiento' => '1990-05-20',
            'municipio_id' => PacienteFactory::municipio()->id,
            'direccion' => 'Calle 1',
            'zona' => Zona::Urbana->value,
            'telefono' => '3001234567',
            'eps_id' => Eps::firstOrCreate(['codigo' => 'EPS-PRUEBA'], ['nombre' => 'EPS de prueba'])->id,
        ], UploadedFile::fake()->image('foto.jpg', 800, 600));

        expect($paciente->fresh()->registro_completo)->toBeTrue();
    });
});
