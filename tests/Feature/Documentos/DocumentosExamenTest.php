<?php

use App\Actions\Documentos\GenerarDocumentoExamen;
use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\Rol;
use App\Enums\TipoDocumentoExamen;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Livewire\Examen\VerHistoria;
use App\Models\Catalogos\Recomendacion;
use App\Models\Catalogos\Remision;
use App\Models\DocumentoExamen;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\PlantillaExamen;
use App\Models\User;
use App\Support\Documentos\ContenidoCertificado;
use App\Support\Documentos\ContenidoHistoria;
use App\Support\Documentos\DatosIps;
use App\Support\Documentos\DocumentosDeExamen;
use App\Support\Documentos\FirmaHistoria;
use App\Support\Examenes\EncabezadoHistoria;
use Database\Factories\OrdenFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * HC-F5-01: historia en PDF y certificado de la empresa, con las últimas plantillas del repositorio.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();
    $this->travelTo('2026-12-15 11:18:00');
    config(['ips' => ['razon_social' => 'Fono IPS S.A.S.', 'nit' => '900.111.222-3', 'codigo_habilitacion' => '5200100001', 'direccion' => 'Calle 1 # 2-3', 'telefono' => '602 000 0000', 'correo' => null, 'logo' => null]]);

    $this->profesional = profesionalConFirma();
    $this->doctora = $this->profesional->usuario;
    $this->actingAs($this->doctora);
});

/** El HTML que se imprime en el certificado. */
function htmlCertificado(Examen $examen): string
{
    return view('pdf.certificado', [
        'tipo' => TipoDocumentoExamen::Certificado, 'ips' => DatosIps::leer(), 'avisos' => [],
        'firma' => FirmaHistoria::paraPdf($examen), 'certificado' => ContenidoCertificado::de($examen),
    ])->render();
}

describe('reserva legal', function () {
    it('el certificado no lleva antecedentes, respuestas, diagnósticos, motivos ni texto libre', function (string $tipo) {
        $remisiones = Remision::where('tipo_examen_id', OrdenFactory::tipoExamen($tipo)->id)->pluck('id');
        $examen = historiaCerrada($tipo, $this->profesional, ['restricciones' => 'Usar protección auditiva'], [
            'recomendaciones' => Recomendacion::where('tipo_examen_id', OrdenFactory::tipoExamen($tipo)->id)->pluck('id')->all(),
            'remisiones' => $remisiones->mapWithKeys(fn ($id) => [$id => ['marcada' => true, 'destino' => 'Neurología', 'motivo' => 'SECRETO motivo']])->all(),
        ]);
        $html = htmlCertificado($examen);

        expect($html)->not->toContain('SECRETO')
            ->and($html)->not->toContain('AB37')->not->toContain('H833')
            ->and($html)->not->toContain('VHI')->not->toContain('PTA')
            ->and($html)->not->toContain('Glicerina')->not->toContain('Lavado de oído')->not->toContain('hallazgos del conducto')
            ->and($html)->toContain('Usar protección auditiva')->toContain('Textiles Ejemplo')->toContain('900123456')->toContain('Ana Torres')
            ->and($html)->toContain('Resolución 1843 de 2025'); // La norma de las evaluaciones ocupacionales (CLAUDE.md §2.4).

        foreach ($examen->plantilla->plantilla()->campos as $campo) {
            if ($campo->enBotones) {
                expect($html)->not->toContain($campo->etiqueta.'<');
            }
        }

        if ($tipo === 'voz') {
            expect($html)->toContain('Neurología')->toContain('Otorrinolaringología');
        }
    })->with(['tamiz', 'voz']);

    it('el resultado sale de lo que dice la plantilla para cada opción', function (string $tipo, string $campo, string $opcion, string $resultado) {
        expect(ContenidoCertificado::de(historiaCerrada($tipo, $this->profesional, [$campo => $opcion, 'restricciones' => '']))['resultado'])->toBe($resultado);
    })->with([
        ['tamiz', 'interpretacion', 'normal_bilateral', 'Normal'],
        ['tamiz', 'interpretacion', 'descenso_unilateral', 'Anormal'],
        ['voz', 'resultado_evaluacion', 'no_concluyente', 'No concluyente'],
    ]);

    it('solo quien ve la historia clínica descarga los documentos', function (Rol $rol, int $estado) {
        $examen = historiaCerrada('voz', $this->profesional);
        $usuario = User::factory()->create()->assignRole($rol->value);

        $this->actingAs($usuario)->get(route('hc.documento', $examen->documentos()->first()))->assertStatus($estado);
    })->with([[Rol::Profesional, 200], [Rol::SuperAdmin, 403], [Rol::Registrador, 403], [Rol::Empresa, 403]]);
});

describe('generación', function () {
    it('al cerrar quedan los dos PDF en el disco privado, con su SHA-256', function (string $tipo) {
        $examen = historiaCerrada($tipo, $this->profesional);

        expect($examen->documentos()->count())->toBe(2);

        foreach ($examen->documentos as $documento) {
            $pdf = Storage::disk('local')->get($documento->ruta);
            expect($pdf)->toStartWith('%PDF-')
                ->and($documento->sha256)->toBe(hash('sha256', $pdf))
                ->and($documento->bytes)->toBe(strlen($pdf))
                ->and($documento->codigo)->toMatch('/\A[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}\z/')
                ->and($documento->es_borrador)->toBeTrue(); // Plantilla y cortes de prueba.
        }

        $this->get(route('hc.documento', $examen->documentos()->where('tipo', 'certificado')->sole()))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', "inline; filename=\"certificado-{$examen->orden->numero}-{$tipo}-v1.pdf\"");
    })->with(['tamiz', 'voz']);

    it('la historia lleva todo lo que se respondió, la firma y las notas', function () {
        $examen = historiaCerrada('tamiz', $this->profesional);
        app(AgregarNotaAclaratoria::class)($examen, $this->doctora, 'Digitación', 'El reposo fue ≥ 16 horas');
        $html = view('pdf.historia', [
            'tipo' => TipoDocumentoExamen::Historia, 'ips' => DatosIps::leer(), 'avisos' => ['prueba'], 'firma' => FirmaHistoria::paraPdf($examen), 'examen' => $examen,
            'encabezado' => EncabezadoHistoria::de($examen), 'secciones' => ContenidoHistoria::secciones($examen), 'calculos' => $examen->calculos, 'notas' => $examen->notas()->get(),
        ])->render();

        foreach (array_filter($examen->plantilla->plantilla()->campos, fn ($c) => $c->impreso && $c->aplica($examen->respuestas)) as $campo) {
            expect($html)->toContain(e($campo->etiqueta === 'Trabajo anterior' ? 'SECRETO empresa anterior' : $campo->etiqueta));
        }

        expect($html)->toContain('SECRETO diagnóstico once')->toContain('SECRETO observación')->toContain('data:image/svg+xml')
            ->toContain('52-1234')->toContain('El reposo fue ≥ 16 horas')->toContain('SIN VALIDEZ')
            ->not->toContain('Incluir SAL');
    });

    it('lo que no se respondió consta en un renglón, y sin restricciones dice «Ninguna»', function () {
        $examen = historiaCerrada('voz', $this->profesional, ['sintomas' => [], 'liquido_diario' => null, 'restricciones' => '']);
        $secciones = collect(ContenidoHistoria::secciones($examen))->flatMap(fn ($s) => $s['bloques']);

        expect($secciones->flatMap(fn ($b) => $b['vacios'])->all())->toBe(['Síntomas que presenta', 'Líquido al día, en litros'])
            ->and($secciones->flatMap(fn ($b) => $b['largos'])->firstWhere('etiqueta', 'Restricciones para el trabajo')['valor'])->toBe('Ninguna.');
    });

    it('SAL, ELI y Larsen van en la historia impresa solo si la profesional los incluye', function (string $incluir, bool $salen) {
        Queue::fake([GenerarDocumentosExamenJob::class]);
        $examen = historiaCerrada('tamiz', $this->profesional, ['incluir_escalas_informe' => $incluir]);
        $html = view('pdf.widgets.resultados_audiometria', ['examen' => $examen, 'calculos' => $examen->calculos])->render();

        expect($html)->toContain('PTA')->and(str_contains($html, 'Larsen</th>'))->toBe($salen);
    })->with([['si', true], ['no', false]]);

    it('cada nota genera otra versión de la historia, conserva la anterior y no toca el certificado', function () {
        $examen = historiaCerrada('voz', $this->profesional);
        $primera = $examen->documentos()->where('tipo', 'historia')->sole();
        app(AgregarNotaAclaratoria::class)($examen, $this->doctora, 'Digitación', 'Corrección');

        expect($examen->documentos()->where('tipo', 'historia')->pluck('version')->all())->toBe([2, 1])
            ->and($examen->documentos()->where('tipo', 'certificado')->pluck('version')->all())->toBe([1])
            ->and(hash('sha256', (string) Storage::disk('local')->get($primera->ruta)))->toBe($primera->sha256);
    });

    it('repetir no duplica, y el comando genera solo lo que falta', function () {
        Queue::fake([GenerarDocumentosExamenJob::class]);
        $examen = historiaCerrada('voz', $this->profesional);
        Queue::assertPushed(GenerarDocumentosExamenJob::class, 1);
        expect(DocumentosDeExamen::pendientes($examen))->toBe([TipoDocumentoExamen::Historia, TipoDocumentoExamen::Certificado]);

        $primero = app(GenerarDocumentoExamen::class)($examen, TipoDocumentoExamen::Historia);
        $segundo = app(GenerarDocumentoExamen::class)($examen, TipoDocumentoExamen::Historia);
        expect($segundo?->id)->toBe($primero?->id);

        $this->artisan('documentos:generar --ahora')->expectsOutputToContain('documentos nuevos: 1')->assertSuccessful();
        $this->artisan('documentos:generar')->expectsOutputToContain('No falta ningún documento')->assertSuccessful();
        expect($examen->documentos()->count())->toBe(2);
    });

    it('conserva la firma y el registro con que se cerró aunque la profesional los cambie', function () {
        Queue::fake([GenerarDocumentosExamenJob::class]);
        $examen = historiaCerrada('voz', $this->profesional);
        $this->profesional->forceFill(['registro_profesional' => '99-9999', 'firma_ruta' => 'firmas/otra.png', 'firma_sha256' => str_repeat('b', 64)])->save();

        expect(FirmaHistoria::paraPdf($examen->fresh())['registro'])->toBe('52-1234');
    });

    it('con una plantilla anterior al certificado solo se genera la historia', function () {
        $voz = OrdenFactory::tipoExamen('voz');
        Queue::fake([GenerarDocumentosExamenJob::class]);
        $examen = historiaCerrada('voz', $this->profesional);
        DB::table('examenes')->where('id', $examen->id)->update(['plantilla_id' => PlantillaExamen::where('tipo_examen_id', $voz->id)->where('version', 1)->value('id')]);

        expect(DocumentosDeExamen::pendientes($examen->fresh()))->toBe([TipoDocumentoExamen::Historia])
            ->and(app(GenerarDocumentoExamen::class)($examen->fresh(), TipoDocumentoExamen::Certificado))->toBeNull();
    });
});

describe('protecciones', function () {
    it('no genera nada si la firma no es la registrada, y no deja archivos sueltos', function () {
        Queue::fake([GenerarDocumentosExamenJob::class]);
        $examen = historiaCerrada('voz', $this->profesional);
        Storage::disk('local')->put('firmas/ana.png', 'otra cosa');

        expect(fn () => app(GenerarDocumentoExamen::class)($examen, TipoDocumentoExamen::Historia))->toThrow(RuntimeException::class, 'firma')
            ->and(DocumentoExamen::count())->toBe(0)
            ->and(Storage::disk('local')->allFiles('documentos'))->toBe([]);
    });

    it('en producción exige los datos de la IPS; fuera de ella marca el documento sin validez', function () {
        Queue::fake([GenerarDocumentosExamenJob::class]);
        $examen = historiaCerrada('voz', $this->profesional);
        config(['ips.nit' => ' ']);

        app()->detectEnvironment(fn () => 'production');
        expect(fn () => app(GenerarDocumentoExamen::class)($examen, TipoDocumentoExamen::Certificado))->toThrow(RuntimeException::class, 'NIT');

        app()->detectEnvironment(fn () => 'testing');
        expect(app(GenerarDocumentoExamen::class)($examen, TipoDocumentoExamen::Certificado)?->es_borrador)->toBeTrue();
    });

    it('no genera documentos de una historia abierta', function () {
        $abierta = Orden::factory()->conTamiz()->create()->examenes()->sole();

        expect(fn () => app(GenerarDocumentoExamen::class)($abierta, TipoDocumentoExamen::Historia))->toThrow(LogicException::class);
    });

    it('no entrega un archivo alterado, y un documento no se edita ni se borra', function () {
        $documento = historiaCerrada('voz', $this->profesional)->documentos()->firstOrFail();

        expect(fn () => $documento->update(['version' => 9]))->toThrow(LogicException::class)
            ->and(fn () => $documento->delete())->toThrow(LogicException::class);

        Storage::disk('local')->put($documento->ruta, '%PDF- alterado');
        $this->get(route('hc.documento', $documento))->assertStatus(409);
        Storage::disk('local')->delete($documento->ruta);
        $this->get(route('hc.documento', $documento))->assertNotFound();
    });
});

it('la historia cerrada ofrece los documentos y avisa mientras se generan', function () {
    Queue::fake([GenerarDocumentosExamenJob::class]);
    $examen = historiaCerrada('voz', $this->profesional);

    $pantalla = Livewire::test(VerHistoria::class, ['examen' => $examen])
        ->assertSee('Se está generando.')
        ->assertDontSee('Abrir PDF')
        ->call('generarDocumentos');
    Queue::assertPushed(GenerarDocumentosExamenJob::class, 2);

    foreach (TipoDocumentoExamen::cases() as $tipo) {
        app(GenerarDocumentoExamen::class)($examen, $tipo);
    }

    $pantalla->call('$refresh')
        ->assertDontSee('Se está generando.')
        ->assertSee('Abrir PDF')
        ->assertSee('Certificado para la empresa');
});
