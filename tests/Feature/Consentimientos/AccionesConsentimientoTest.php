<?php

use App\Actions\Consentimientos\RegistrarConsentimiento;
use App\Enums\Firmante;
use App\Enums\Rol;
use App\Enums\TipoTextoLegal;
use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\TextoLegal;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TextosLegalesSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, TextosLegalesSeeder::class]);
    Storage::fake((string) config('registro.disco_archivos'));
    $this->registrador = User::factory()->create()->assignRole(Rol::Registrador->value);
});

/**
 * Firma de prueba como data-URI PNG: con un trazo, o en blanco.
 */
function firmaDePrueba(bool $conTrazo = true, int $ancho = 600, int $alto = 200): string
{
    $imagen = imagecreatetruecolor($ancho, $alto);
    imagesavealpha($imagen, true);
    imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 255, 255, 255, 127));

    if ($conTrazo) {
        imagesetthickness($imagen, 3);
        imageline($imagen, 40, 150, (int) ($ancho * 0.8), 50, imagecolorallocate($imagen, 20, 30, 40));
    }

    ob_start();
    imagepng($imagen);
    $png = (string) ob_get_clean();
    imagedestroy($imagen);

    return 'data:image/png;base64,'.base64_encode($png);
}

/** @return array<string, int> */
function textosVigentes(): array
{
    return collect(TipoTextoLegal::cases())
        ->mapWithKeys(fn (TipoTextoLegal $tipo) => [$tipo->value => TextoLegal::vigente($tipo)->id])
        ->all();
}

function firmarOrden(Orden $orden, ?array $aceptados = null, ?string $firma = null): Collection
{
    return app(RegistrarConsentimiento::class)($orden, $aceptados ?? textosVigentes(), $firma ?? firmaDePrueba(), test()->registrador);
}

function erroresAlFirmar(Orden $orden, ?array $aceptados = null, mixed $firma = null): array
{
    try {
        app(RegistrarConsentimiento::class)($orden, $aceptados ?? textosVigentes(), $firma ?? firmaDePrueba(), test()->registrador);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

describe('registrar', function () {
    it('guarda los dos documentos con la versión exacta, una sola firma en disco privado y su hash', function () {
        $orden = Orden::factory()->create();

        $consentimientos = firmarOrden($orden);

        expect($consentimientos)->toHaveCount(2)
            ->and($orden->fresh()->tieneConsentimiento())->toBeTrue();

        $ruta = $consentimientos->first()->firma_ruta;
        $disco = Storage::disk((string) config('registro.disco_archivos'));

        expect($consentimientos->pluck('firma_ruta')->unique()->all())->toBe([$ruta])
            ->and($disco->exists($ruta))->toBeTrue()
            ->and($consentimientos->first()->firma_sha256)->toBe(hash('sha256', $disco->get($ruta)))
            ->and($consentimientos->first()->registrado_por)->toBe($this->registrador->id);

        foreach ($consentimientos as $consentimiento) {
            expect($consentimiento->texto_legal_id)->toBe(TextoLegal::vigente($consentimiento->tipo)->id);
        }
    });

    it('firma el paciente si la orden no requiere acompañante', function () {
        $paciente = Paciente::factory()->create(['primer_nombre' => 'Laura', 'segundo_nombre' => null, 'primer_apellido' => 'Gómez', 'segundo_apellido' => null]);

        $consentimiento = firmarOrden(Orden::factory()->create(['paciente_id' => $paciente->id]))->first();

        expect($consentimiento->firmante)->toBe(Firmante::Paciente)
            ->and($consentimiento->firmante_nombre)->toBe('Laura Gómez')
            ->and($consentimiento->firmante_documento)->toBe($paciente->numero_documento);
    });

    it('firma el acompañante si la orden lo requiere', function () {
        $orden = Orden::factory()->create([
            'requiere_acompanante' => true,
            'acompanante_nombre' => 'Rosa Ríos',
            'acompanante_documento' => '52123456',
            'acompanante_parentesco' => 'Madre',
            'acompanante_telefono' => '3105551234',
        ]);

        $consentimiento = firmarOrden($orden)->first();

        expect($consentimiento->firmante)->toBe(Firmante::Acompanante)
            ->and($consentimiento->firmante_nombre)->toBe('Rosa Ríos')
            ->and($consentimiento->firmante_documento)->toBe('52123456');
    });

    it('queda en la auditoría', function () {
        $consentimiento = firmarOrden(Orden::factory()->create())->first();

        expect($consentimiento->audits()->where('event', 'created')->exists())->toBeTrue();
    });
});

describe('reglas', function () {
    it('sin firma, o con la firma en blanco, no se registra', function (mixed $firma) {
        $orden = Orden::factory()->create();

        expect(erroresAlFirmar($orden, firma: $firma))->toHaveKey('firma')
            ->and(Consentimiento::count())->toBe(0)
            ->and(Storage::disk((string) config('registro.disco_archivos'))->allFiles())->toBe([]);
    })->with([
        'vacía' => '',
        'en blanco' => fn () => firmaDePrueba(conTrazo: false),
        'no es PNG' => 'data:image/jpeg;base64,'.base64_encode('no es una imagen'),
        'texto cualquiera' => 'hola',
    ]);

    it('exige aceptar los dos documentos', function () {
        $aceptados = textosVigentes();
        unset($aceptados[TipoTextoLegal::AutorizacionDatos->value]);

        expect(erroresAlFirmar(Orden::factory()->create(), $aceptados))->toHaveKey('aceptados.autorizacion_datos')
            ->and(Consentimiento::count())->toBe(0);
    });

    it('no registra si se publicó otra versión mientras se mostraba la anterior', function () {
        $mostrados = textosVigentes();
        TextoLegal::create([
            'tipo' => TipoTextoLegal::ConsentimientoExamen, 'version' => 2, 'titulo' => 'Consentimiento v2',
            'contenido' => 'Texto nuevo', 'sha256' => hash('sha256', 'Texto nuevo'), 'es_borrador' => false, 'publicado_en' => now(),
        ]);

        expect(erroresAlFirmar(Orden::factory()->create(), $mostrados))->toHaveKey('aceptados.consentimiento_examen');
    });

    it('no deja firmar un texto en borrador donde no se permite (producción)', function () {
        config(['consentimientos.permitir_borrador' => false]);

        expect(erroresAlFirmar(Orden::factory()->create()))->toHaveKeys(['aceptados.consentimiento_examen', 'aceptados.autorizacion_datos']);
    });

    it('una orden se firma una sola vez', function () {
        $orden = Orden::factory()->create();
        firmarOrden($orden);

        expect(erroresAlFirmar($orden))->toHaveKey('orden')
            ->and(Consentimiento::count())->toBe(2);
    });
});

describe('inmutabilidad', function () {
    it('lo firmado no se edita ni se borra', function () {
        $consentimiento = firmarOrden(Orden::factory()->create())->first();

        expect(fn () => $consentimiento->update(['firmante_nombre' => 'Otra persona']))->toThrow(LogicException::class)
            ->and(fn () => $consentimiento->delete())->toThrow(LogicException::class);
    });

    it('una versión publicada de un texto no cambia: publicar otra no altera lo firmado', function () {
        $consentimiento = firmarOrden(Orden::factory()->create())->first();
        $texto = $consentimiento->textoLegal;
        $original = $texto->contenido;

        expect(fn () => $texto->update(['contenido' => 'otro']))->toThrow(LogicException::class)
            ->and($texto->fresh()->contenido)->toBe($original);

        TextoLegal::create([
            'tipo' => $texto->tipo, 'version' => $texto->version + 1, 'titulo' => 'Nueva', 'contenido' => 'Texto nuevo',
            'sha256' => hash('sha256', 'Texto nuevo'), 'es_borrador' => false, 'publicado_en' => now(),
        ]);

        expect($consentimiento->fresh()->textoLegal->contenido)->toBe($original);
    });

    it('la base rechaza guardar un documento con el tipo de otro', function () {
        $consentimiento = firmarOrden(Orden::factory()->create())->firstWhere('tipo', TipoTextoLegal::ConsentimientoExamen);
        $autorizacion = TextoLegal::vigente(TipoTextoLegal::AutorizacionDatos);

        expect(fn () => DB::table('consentimientos')->where('id', $consentimiento->id)->update(['texto_legal_id' => $autorizacion->id]))
            ->toThrow(QueryException::class);
    });
});
