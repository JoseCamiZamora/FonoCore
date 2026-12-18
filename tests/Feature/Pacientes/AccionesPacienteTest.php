<?php

use App\Actions\Pacientes\ActualizarPaciente;
use App\Actions\Pacientes\RegistrarPaciente;
use App\Enums\Rol;
use App\Enums\Zona;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Empresa;
use App\Models\Paciente;
use App\Models\User;
use Database\Factories\PacienteFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Storage::fake((string) config('registro.disco_archivos'));
    $this->colombia = Pais::firstOrCreate(['codigo' => (string) config('registro.pais_colombia')], ['nombre' => 'Colombia']);
});

/**
 * Datos válidos de un paciente con cédula, independiente y solo con los obligatorios.
 *
 * @return array<string, mixed>
 */
function datosDePaciente(array $cambios = []): array
{
    return array_merge([
        'tipo_documento_id' => PacienteFactory::tipoDocumento('CC')->id,
        'numero_documento' => '1.032.456.789',
        'primer_nombre' => '  María  ',
        'primer_apellido' => 'Pérez',
        'sexo_id' => Sexo::firstOrCreate(['codigo' => 'M'], ['nombre' => 'Mujer'])->id,
        'fecha_nacimiento' => '1990-05-20',
        'municipio_id' => PacienteFactory::municipio()->id,
        'direccion' => 'Calle 10 # 20-30',
        'zona' => Zona::Urbana->value,
        'telefono' => '300 123 4567',
        'eps_id' => Eps::firstOrCreate(['codigo' => 'EPS-PRUEBA'], ['nombre' => 'EPS de prueba'])->id,
        'es_independiente' => true,
    ], $cambios);
}

function fotoDePrueba(int $ancho = 1600, int $alto = 1200): UploadedFile
{
    return UploadedFile::fake()->image('foto.jpg', $ancho, $alto);
}

function registrarPaciente(array $cambios = [], ?UploadedFile $foto = null, ?UploadedFile $certificado = null): Paciente
{
    return app(RegistrarPaciente::class)(datosDePaciente($cambios), $foto ?? fotoDePrueba(), $certificado);
}

function erroresAlRegistrar(array $cambios = [], ?UploadedFile $foto = null, bool $sinFoto = false): array
{
    try {
        app(RegistrarPaciente::class)(datosDePaciente($cambios), $sinFoto ? null : ($foto ?? fotoDePrueba()));
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

describe('registrar', function () {
    it('registra un paciente completo con los datos limpios y la nacionalidad colombiana', function () {
        $paciente = registrarPaciente();

        expect($paciente->numero_documento)->toBe('1032456789')
            ->and($paciente->primer_nombre)->toBe('María')
            ->and($paciente->nacionalidad_id)->toBe($this->colombia->id)
            ->and($paciente->registro_completo)->toBeTrue()
            ->and($paciente->es_independiente)->toBeTrue()
            ->and($paciente->empresa_id)->toBeNull()
            ->and($paciente->zona)->toBe(Zona::Urbana);
    });

    it('no guarda si falta cualquier obligatorio', function (string $campo) {
        expect(erroresAlRegistrar([$campo => null]))->toHaveKey($campo);
        expect(Paciente::count())->toBe(0);
    })->with([
        'tipo_documento_id', 'numero_documento', 'primer_nombre', 'primer_apellido', 'sexo_id',
        'fecha_nacimiento', 'municipio_id', 'direccion', 'zona', 'telefono', 'eps_id',
    ]);

    it('no guarda sin foto', function () {
        expect(erroresAlRegistrar(sinFoto: true))->toHaveKey('foto');
    });

    it('guarda aunque falten todos los opcionales', function () {
        $paciente = registrarPaciente([
            'segundo_nombre' => '', 'segundo_apellido' => '', 'telefono_secundario' => '', 'correo' => '',
            'arl_id' => null, 'afp_id' => null, 'identidad_genero_id' => null, 'grupo_etnico_id' => null,
            'estado_civil_id' => null, 'nivel_educativo_id' => null, 'cuoc_id' => null, 'composicion_familiar' => '',
        ]);

        expect($paciente->registro_completo)->toBeTrue()
            ->and($paciente->segundo_nombre)->toBeNull()
            ->and($paciente->correo)->toBeNull();
    });

    it('pide la nacionalidad solo si el documento no es colombiano', function () {
        $pasaporte = PacienteFactory::tipoDocumento('PA')->id;

        expect(erroresAlRegistrar(['tipo_documento_id' => $pasaporte, 'numero_documento' => 'AB123456']))
            ->toHaveKey('nacionalidad_id');

        $venezuela = Pais::create(['codigo' => '862', 'nombre' => 'Venezuela']);
        $paciente = registrarPaciente(['tipo_documento_id' => $pasaporte, 'numero_documento' => 'ab123456', 'nacionalidad_id' => $venezuela->id]);

        expect($paciente->nacionalidad_id)->toBe($venezuela->id)
            ->and($paciente->numero_documento)->toBe('AB123456');
    });

    it('con documento colombiano ignora la nacionalidad que llegue y pone Colombia', function () {
        $otro = Pais::create(['codigo' => '862', 'nombre' => 'Venezuela']);

        expect(registrarPaciente(['nacionalidad_id' => $otro->id])->nacionalidad_id)->toBe($this->colombia->id);
    });

    it('rechaza letras en un documento colombiano', function () {
        expect(erroresAlRegistrar(['numero_documento' => '10A3']))->toHaveKey('numero_documento');
    });

    it('guarda la cédula sin el formato: puntos, espacios y guiones', function () {
        expect(registrarPaciente(['numero_documento' => '1.099-888 777'])->numero_documento)->toBe('1099888777');
    });

    it('rechaza un correo sin el dominio completo', function () {
        expect(erroresAlRegistrar(['correo' => 'ana@gmail']))->toHaveKey('correo')
            ->and(erroresAlRegistrar(['correo' => 'ana@gmail.com']))->not->toHaveKey('correo');
    });

    it('rechaza el NIT como documento de un paciente', function () {
        expect(erroresAlRegistrar(['tipo_documento_id' => PacienteFactory::tipoDocumento('NI')->id]))->toHaveKey('tipo_documento_id');
    });

    it('rechaza un documento duplicado con un mensaje claro', function () {
        registrarPaciente();

        expect(erroresAlRegistrar(['numero_documento' => '1032456789'])['numero_documento'][0])
            ->toBe('Ya existe un paciente con este tipo y número de documento.');
    });

    it('rechaza un paciente sin empresa y sin la marca de Independiente', function () {
        expect(erroresAlRegistrar(['es_independiente' => false])['empresa_id'][0])
            ->toBe('Elija la empresa actual o marque Independiente.');
    });

    it('guarda la empresa actual, y la quita si se marca Independiente', function () {
        $empresa = Empresa::factory()->create();

        expect(registrarPaciente(['es_independiente' => false, 'empresa_id' => $empresa->id])->empresa_id)->toBe($empresa->id);
        expect(registrarPaciente(['numero_documento' => '52000111', 'empresa_id' => $empresa->id])->empresa_id)->toBeNull();
    });

    it('no deja elegir una empresa ni una EPS inactivas', function () {
        $empresa = Empresa::factory()->inactiva()->create();
        $eps = Eps::create(['codigo' => 'EPS-VIEJA', 'nombre' => 'EPS liquidada', 'activo' => false]);

        expect(erroresAlRegistrar(['es_independiente' => false, 'empresa_id' => $empresa->id, 'eps_id' => $eps->id]))
            ->toHaveKeys(['empresa_id', 'eps_id']);
    });

    it('acepta la EPS "No recuerda"', function () {
        $this->seed(CatalogosBaseSeeder::class);
        $noRecuerda = Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->sole();

        expect(registrarPaciente(['eps_id' => $noRecuerda->id])->eps_id)->toBe($noRecuerda->id);
    });

    it('rechaza una fecha de nacimiento futura', function () {
        expect(erroresAlRegistrar(['fecha_nacimiento' => now()->addDay()->format('Y-m-d')]))->toHaveKey('fecha_nacimiento');
    });
});

describe('foto', function () {
    it('la guarda comprimida en JPG, con el lado más largo reducido, en el disco privado', function () {
        $paciente = registrarPaciente(foto: UploadedFile::fake()->image('foto.png', 2000, 1000));

        $disco = Storage::disk((string) config('registro.disco_archivos'));
        [$ancho, $alto, $tipo] = getimagesizefromstring($disco->get($paciente->foto_ruta));

        expect($paciente->foto_ruta)->toStartWith(config('registro.carpeta_fotos').'/')->toEndWith('.jpg')
            ->and([$ancho, $alto])->toBe([800, 400])
            ->and($tipo)->toBe(IMAGETYPE_JPEG)
            ->and(config('filesystems.disks.'.config('registro.disco_archivos').'.visibility', 'private'))->not->toBe('public');
    });

    it('no agranda una foto pequeña', function () {
        $paciente = registrarPaciente(foto: fotoDePrueba(320, 240));

        [$ancho, $alto] = getimagesizefromstring(Storage::disk((string) config('registro.disco_archivos'))->get($paciente->foto_ruta));

        expect([$ancho, $alto])->toBe([320, 240]);
    });

    it('rechaza archivos que no son imágenes', function () {
        expect(erroresAlRegistrar(foto: UploadedFile::fake()->create('foto.pdf', 100, 'application/pdf')))->toHaveKey('foto');
    });

    it('al cambiarla conserva la anterior', function () {
        $paciente = registrarPaciente();
        $anterior = $paciente->foto_ruta;

        app(ActualizarPaciente::class)($paciente, datosDePaciente(), fotoDePrueba());

        expect($paciente->fresh()->foto_ruta)->not->toBe($anterior);
        Storage::disk((string) config('registro.disco_archivos'))->assertExists($anterior);
    });
});

describe('certificado de discapacidad', function () {
    it('lo guarda solo si la discapacidad está marcada', function () {
        $certificado = UploadedFile::fake()->create('certificado.pdf', 200, 'application/pdf');

        expect(fn () => registrarPaciente(certificado: $certificado))->toThrow(ValidationException::class);

        $paciente = registrarPaciente(['tiene_discapacidad' => true], certificado: $certificado);

        expect($paciente->tiene_discapacidad)->toBeTrue()
            ->and($paciente->certificado_discapacidad_ruta)->toEndWith('.pdf');
        Storage::disk((string) config('registro.disco_archivos'))->assertExists($paciente->certificado_discapacidad_ruta);
    });

    it('rechaza un certificado más grande que el límite', function () {
        $grande = UploadedFile::fake()->create('certificado.pdf', (int) config('registro.certificado_max_kb') + 1, 'application/pdf');

        expect(fn () => registrarPaciente(['tiene_discapacidad' => true], certificado: $grande))->toThrow(ValidationException::class);
    });

    it('al desmarcar la discapacidad el paciente deja de tener certificado, pero el archivo se conserva', function () {
        $paciente = registrarPaciente(['tiene_discapacidad' => true], certificado: UploadedFile::fake()->create('c.pdf', 10, 'application/pdf'));
        $ruta = $paciente->certificado_discapacidad_ruta;

        app(ActualizarPaciente::class)($paciente, datosDePaciente(['tiene_discapacidad' => false]));

        expect($paciente->fresh()->certificado_discapacidad_ruta)->toBeNull();
        Storage::disk((string) config('registro.disco_archivos'))->assertExists($ruta);
    });
});

describe('actualizar', function () {
    it('corrige datos sin pedir otra vez la foto', function () {
        $paciente = registrarPaciente();

        app(ActualizarPaciente::class)($paciente, datosDePaciente(['direccion' => 'Carrera 7 # 1-1']));

        expect($paciente->fresh()->direccion)->toBe('Carrera 7 # 1-1');
    });

    it('permite corregir el número de documento, pero no ponerle el de otro paciente', function () {
        $paciente = registrarPaciente();
        registrarPaciente(['numero_documento' => '52000111']);

        app(ActualizarPaciente::class)($paciente, datosDePaciente(['numero_documento' => '1032456780']));
        expect($paciente->fresh()->numero_documento)->toBe('1032456780');

        expect(fn () => app(ActualizarPaciente::class)($paciente, datosDePaciente(['numero_documento' => '52000111'])))
            ->toThrow(ValidationException::class);
    });

    it('conserva una EPS que se desactivó después de registrar al paciente', function () {
        $eps = Eps::create(['codigo' => 'EPS-X', 'nombre' => 'EPS que cerró']);
        $paciente = registrarPaciente(['eps_id' => $eps->id]);
        $eps->forceFill(['activo' => false])->save();

        app(ActualizarPaciente::class)($paciente, datosDePaciente(['eps_id' => $eps->id, 'direccion' => 'Otra 1']));

        expect($paciente->fresh()->eps_id)->toBe($eps->id);
    });

    it('completa un registro importado sin foto al guardar con la foto y los obligatorios', function () {
        $paciente = Paciente::factory()->create();
        $paciente->forceFill(['foto_ruta' => null, 'registro_completo' => false])->save();

        app(ActualizarPaciente::class)($paciente, datosDePaciente(['numero_documento' => $paciente->numero_documento]), fotoDePrueba());

        expect($paciente->fresh()->registro_completo)->toBeTrue();
    });

    it('deja en la auditoría quién hizo el cambio', function () {
        $registrador = User::factory()->create()->assignRole(Rol::Registrador->value);
        $paciente = registrarPaciente();

        $this->actingAs($registrador);
        app(ActualizarPaciente::class)($paciente, datosDePaciente(['direccion' => 'Calle nueva 1']));

        $cambio = $paciente->audits()->where('event', 'updated')->sole();
        expect($cambio->user_id)->toBe($registrador->id)
            ->and($cambio->old_values['direccion'])->toBe('Calle 10 # 20-30');
    });
});
