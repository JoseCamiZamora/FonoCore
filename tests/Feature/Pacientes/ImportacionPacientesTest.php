<?php

use App\Actions\Pacientes\ImportarPacientes;
use App\Enums\EstadoImportacion;
use App\Enums\Rol;
use App\Exports\PlantillaPacientesExport;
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
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Storage::fake((string) config('registro.disco_archivos'));
    Pais::firstOrCreate(['codigo' => (string) config('registro.pais_colombia')], ['nombre' => 'Colombia']);
    PacienteFactory::tipoDocumento('CC')->forceFill(['nombre' => 'Cédula de ciudadanía'])->save();
    PacienteFactory::tipoDocumento('NI');
    PacienteFactory::municipio();
    Sexo::firstOrCreate(['codigo' => 'M'], ['nombre' => 'Mujer']);
    Eps::firstOrCreate(['codigo' => 'EPS-PRUEBA'], ['nombre' => 'EPS de prueba']);

    $this->empresa = Empresa::factory()->create();
    $this->usuario = User::factory()->create()->assignRole(Rol::Registrador->value);
});

/**
 * Excel de prueba con la fila de encabezados de la plantilla y las filas dadas (encabezado => valor).
 *
 * @param  list<array<string, mixed>>  $filas
 */
function excelDePacientes(array $filas, ?array $encabezados = null): UploadedFile
{
    $encabezados ??= array_map(fn (array $c) => ColumnasImportacion::encabezado($c), ColumnasImportacion::COLUMNAS);
    $libro = new Spreadsheet;
    $hoja = $libro->getActiveSheet();
    $hoja->fromArray($encabezados, null, 'A1');

    foreach ($filas as $i => $fila) {
        $valores = [];
        foreach ($encabezados as $encabezado) {
            $valores[] = $fila[rtrim($encabezado, ' *')] ?? null;
        }
        $hoja->fromArray($valores, null, 'A'.($i + 2), true);
    }

    $ruta = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    IOFactory::createWriter($libro, 'Xlsx')->save($ruta);

    return new UploadedFile($ruta, 'empleados.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

function filaValida(array $cambios = []): array
{
    return array_merge([
        'Tipo de documento' => 'Cédula de ciudadanía',
        'Número de documento' => '1.032.456.789',
        'Primer nombre' => 'María',
        'Primer apellido' => 'Pérez',
    ], $cambios);
}

function importarExcelDePacientes(array $filas): ImportacionPacientes
{
    return app(ImportarPacientes::class)(excelDePacientes($filas), test()->empresa->id, test()->usuario)->fresh();
}

describe('importar', function () {
    it('crea los nuevos con registro incompleto y la empresa elegida', function () {
        $importacion = importarExcelDePacientes([
            filaValida(),
            filaValida(['Número de documento' => '52987654', 'Primer nombre' => 'Ana', 'Primer apellido' => 'Ruiz', 'EPS' => 'eps de prueba', 'Sexo biológico' => 'MUJER', 'Ciudad (código DIVIPOLA)' => '11001', 'Fecha de nacimiento (AAAA-MM-DD)' => '1990-05-20', 'Zona' => 'Urbana']),
        ]);

        expect($importacion->estado)->toBe(EstadoImportacion::Terminada)
            ->and($importacion->creados)->toBe(2)
            ->and($importacion->rechazados)->toBe(0)
            ->and(Paciente::count())->toBe(2);

        $ana = Paciente::where('numero_documento', '52987654')->sole();

        expect($ana->registro_completo)->toBeFalse()
            ->and($ana->empresa_id)->toBe($this->empresa->id)
            ->and($ana->es_independiente)->toBeFalse()
            ->and($ana->eps?->codigo)->toBe('EPS-PRUEBA')
            ->and($ana->fecha_nacimiento?->format('Y-m-d'))->toBe('1990-05-20')
            ->and($ana->municipio?->codigo)->toBe('11001')
            ->and($ana->nacionalidad?->codigo)->toBe((string) config('registro.pais_colombia'))
            ->and(Paciente::where('numero_documento', '1032456789')->exists())->toBeTrue();
    });

    it('cuenta y explica las filas válidas, duplicadas e inválidas', function () {
        $importacion = importarExcelDePacientes([
            filaValida(),
            filaValida(['Primer nombre' => 'Repetida']),
            filaValida(['Número de documento' => '79123456', 'EPS' => 'EPS inventada']),
            filaValida(['Número de documento' => '1.03.2x']),
            filaValida(['Número de documento' => '80111222', 'Primer apellido' => '']),
            filaValida(['Número de documento' => '80111333', 'Ciudad (código DIVIPOLA)' => 'Bogotá']),
        ]);

        expect($importacion->creados)->toBe(1)
            ->and($importacion->rechazados)->toBe(5)
            ->and(collect($importacion->rechazos)->pluck('fila')->all())->toBe([3, 4, 5, 6, 7]);

        $motivos = collect($importacion->rechazos)->mapWithKeys(fn (array $r) => [$r['fila'] => implode(' ', $r['motivos'])]);

        expect($motivos[3])->toContain('Documento repetido: ya viene en la fila 2.')
            ->and($motivos[4])->toContain('EPS «EPS inventada» no existe')
            ->and($motivos[5])->toContain('solo dígitos')
            ->and($motivos[6])->toContain('primer apellido')
            ->and($motivos[7])->toContain('código DIVIPOLA');
    });

    it('no duplica a un paciente existente: cambia su empresa y solo llena lo que le faltaba', function () {
        $existente = Paciente::factory()->create([
            'tipo_documento_id' => PacienteFactory::tipoDocumento('CC')->id,
            'numero_documento' => '1032456789',
            'primer_nombre' => 'Original',
            'telefono' => '3001112233',
            'correo' => null,
        ]);

        $importacion = importarExcelDePacientes([filaValida(['Primer nombre' => 'Cambiado', 'Teléfono' => '3109998877', 'Correo' => 'MARIA@EJEMPLO.COM'])]);

        $existente->refresh();

        expect($importacion->actualizados)->toBe(1)
            ->and($importacion->creados)->toBe(0)
            ->and(Paciente::count())->toBe(1)
            ->and($existente->primer_nombre)->toBe('Original')
            ->and($existente->telefono)->toBe('3001112233')
            ->and($existente->correo)->toBe('maria@ejemplo.com')
            ->and($existente->empresa_id)->toBe($this->empresa->id)
            ->and($existente->es_independiente)->toBeFalse()
            ->and($existente->registro_completo)->toBeTrue();
    });

    it('lee documentos escritos como número y fechas con formato de fecha de Excel', function () {
        importarExcelDePacientes([filaValida(['Número de documento' => 1032456789, 'Fecha de nacimiento (AAAA-MM-DD)' => FechaExcel::PHPToExcel(new DateTime('1985-02-28')), 'Ciudad (código DIVIPOLA)' => 11001])]);

        $paciente = Paciente::sole();

        expect($paciente->numero_documento)->toBe('1032456789')
            ->and($paciente->fecha_nacimiento?->format('Y-m-d'))->toBe('1985-02-28')
            ->and($paciente->municipio?->codigo)->toBe('11001');
    });

    it('cada paciente creado queda en la auditoría', function () {
        importarExcelDePacientes([filaValida()]);

        expect(Paciente::sole()->audits()->where('event', 'created')->exists())->toBeTrue();
    });

    it('borra el archivo subido al terminar', function () {
        $importacion = importarExcelDePacientes([filaValida()]);

        expect($importacion->ruta_archivo)->toBeNull()
            ->and(Storage::disk((string) config('registro.disco_archivos'))->allFiles())->toBe([]);
    });
});

describe('archivo', function () {
    it('falla con un mensaje claro si faltan columnas obligatorias', function () {
        $importacion = app(ImportarPacientes::class)(
            excelDePacientes([['Número de documento' => '1', 'Primer nombre' => 'X']], ['Número de documento', 'Primer nombre']),
            $this->empresa->id,
            $this->usuario,
        )->fresh();

        expect($importacion->estado)->toBe(EstadoImportacion::Fallida)
            ->and($importacion->error)->toContain('Faltan columnas obligatorias: Tipo de documento, Primer apellido')
            ->and(Paciente::count())->toBe(0)
            ->and($importacion->ruta_archivo)->toBeNull();
    });

    it('rechaza un archivo con más filas que el límite', function () {
        config(['registro.importacion_max_filas' => 2]);

        $importacion = importarExcelDePacientes([filaValida(), filaValida(['Número de documento' => '2']), filaValida(['Número de documento' => '3'])]);

        expect($importacion->estado)->toBe(EstadoImportacion::Fallida)
            ->and($importacion->error)->toContain('el máximo es 2')
            ->and(Paciente::count())->toBe(0);
    });

    it('exige un .xlsx y una empresa activa', function () {
        $errores = fn (?UploadedFile $archivo, mixed $empresa) => rescue(
            fn () => app(ImportarPacientes::class)($archivo, $empresa, $this->usuario) && [],
            fn (ValidationException $e) => $e->errors(),
            false,
        );

        expect($errores(UploadedFile::fake()->create('lista.csv', 10, 'text/csv'), $this->empresa->id))->toHaveKey('archivo')
            ->and($errores(null, $this->empresa->id))->toHaveKey('archivo')
            ->and($errores(excelDePacientes([filaValida()]), Empresa::factory()->create(['activo' => false])->id))->toHaveKey('empresa_id')
            ->and(ImportacionPacientes::count())->toBe(0);
    });
});

describe('plantilla', function () {
    it('trae los encabezados, las instrucciones y las listas con los catálogos activos', function () {
        Eps::firstOrCreate(['codigo' => 'EPS-INACTIVA'], ['nombre' => 'EPS cerrada'])->forceFill(['activo' => false])->save();

        $ruta = tempnam(sys_get_temp_dir(), 'plt').'.xlsx';
        file_put_contents($ruta, Excel::raw(new PlantillaPacientesExport, Maatwebsite\Excel\Excel::XLSX));
        $libro = IOFactory::load($ruta);

        expect($libro->getSheetNames())->toBe(['Pacientes', 'Instrucciones', 'Listas']);

        $encabezados = $libro->getSheetByName('Pacientes')->rangeToArray('A1:R1')[0];
        $listas = collect($libro->getSheetByName('Listas')->toArray())->flatten()->filter()->all();

        expect($encabezados[0])->toBe('Tipo de documento *')
            ->and(ColumnasImportacion::mapa($encabezados))->toHaveCount(count(ColumnasImportacion::COLUMNAS))
            ->and($listas)->toContain('EPS de prueba', 'Cédula de ciudadanía', 'Urbana')
            ->and($listas)->not->toContain('EPS cerrada', 'Documento NI')
            ->and($libro->getSheetByName('Pacientes')->getCell('P2')->getDataValidation()->getType())->toBe('list');
    });
});
