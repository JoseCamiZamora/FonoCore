<?php

use App\Actions\Documentos\ArmarZipCertificados;
use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\Rol;
use App\Enums\TipoDocumentoExamen;
use App\Livewire\Portal\Certificados;
use App\Livewire\Portal\DescargarVarios;
use App\Models\DescargaCertificado;
use App\Models\DocumentoExamen;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\User;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * HC-F5-04: descargar varios certificados en un ZIP desde el portal de empresa.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();
    $this->travelTo('2026-12-15 11:18:00');

    $this->profesional = profesionalConFirma();
    $this->voz = historiaCerrada('voz', $this->profesional, ['resultado_evaluacion' => 'normal']);
    $this->tamiz = historiaCerrada('tamiz', $this->profesional);
    $this->ajena = historiaCerrada('voz', $this->profesional);
    $this->ajena->orden->forceFill(['empresa_convenio_id' => Empresa::factory()->create()->id])->saveQuietly();

    $this->empresa = $this->voz->orden->empresaConvenio;
    $this->usuario = User::factory()->create()->assignRole(Rol::Empresa->value);
    $this->usuario->forceFill(['empresa_id' => $this->empresa->id])->save();
});

function certificadoDe(Examen $examen): DocumentoExamen
{
    return DocumentoExamen::withoutGlobalScopes()->where('examen_id', $examen->id)->where('tipo', TipoDocumentoExamen::Certificado)->orderByDesc('version')->firstOrFail();
}

/**
 * Confirma con la contraseña y abre el ZIP.
 *
 * @return array<string, string> nombre => contenido
 */
function descargarZip(Testable $pantalla): array
{
    $pantalla->call('pedir')->assertSet('confirmando', true)->set('contrasena', 'password')->call('descargar')->assertHasNoErrors();
    expect(json_encode($pantalla->effects['xjs'] ?? [], JSON_UNESCAPED_SLASHES))->toContain('certificados.zip');
    $respuesta = test()->get(route('portal.certificados-zip'))->assertOk()->assertDownload('certificados-2026-12-01-a-2026-12-15.zip');

    $zip = new ZipArchive;
    expect($zip->open($respuesta->baseResponse->getFile()->getPathname()))->toBeTrue();
    $archivos = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $archivos[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }
    $zip->close();

    return $archivos;
}

it('entrega los certificados de la empresa, los registra y después ya no son nuevos', function () {
    $this->actingAs($this->usuario);
    $this->get(route('portal.inicio'))->assertOk()->assertSee('Descargar varios');

    $pantalla = Livewire::test(DescargarVarios::class)
        ->assertSee('Hay 2 certificados.')
        ->assertDontSee($this->voz->orden->paciente->nombre_completo)
        ->assertDontSee($this->voz->orden->paciente->numero_documento);

    $archivos = descargarZip($pantalla);
    $esperados = [certificadoDe($this->voz), certificadoDe($this->tamiz)];

    expect(array_keys($archivos))->toEqualCanonicalizing(array_map(fn ($d) => $d->nombreArchivo(), $esperados))
        ->and(hash('sha256', $archivos[$esperados[0]->nombreArchivo()]))->toBe($esperados[0]->sha256)
        ->and(DescargaCertificado::pluck('documento_id')->all())->toEqualCanonicalizing(array_map(fn ($d) => $d->id, $esperados))
        ->and(DescargaCertificado::pluck('usuario_id')->unique()->all())->toBe([$this->usuario->id]);

    $pantalla->assertSee('Descarga en camino')->call('volver')->assertSee('No hay certificados en ese periodo.')
        ->set('nuevos', false)->assertSee('Hay 2 certificados.')->assertSee('Incluye los que ya descargó');
});

it('un certificado corregido vuelve a ser nuevo y sale solo su última versión', function () {
    $this->actingAs($this->usuario);
    descargarZip(Livewire::test(DescargarVarios::class));

    $this->actingAs($this->profesional->usuario);
    app(AgregarNotaAclaratoria::class)($this->voz, $this->profesional->usuario, 'Error', 'Texto', ['resultado' => 'anormal', 'restricciones' => null]);

    $this->actingAs($this->usuario);
    $archivos = descargarZip(Livewire::test(DescargarVarios::class)->assertSee('Hay 1 certificado.')->assertSee('1 corregido'));

    expect(array_keys($archivos))->toBe([certificadoDe($this->voz)->nombreArchivo()])
        ->and(certificadoDe($this->voz)->version)->toBe(2);
});

it('filtra por fecha del examen y por tipo', function () {
    DB::table('examenes')->where('id', $this->voz->id)->update(['iniciado_en' => '2026-11-30 23:59:00-05']);
    $this->actingAs($this->usuario);

    Livewire::test(DescargarVarios::class)
        ->assertSee('Hay 1 certificado.')
        ->set('desde', '2026-11-30')->assertSee('Hay 2 certificados.')
        ->set('hasta', '2026-11-30')->assertSee('Hay 1 certificado.')
        ->set('examen', (string) $this->tamiz->tipo_examen_id)->assertSee('No hay certificados en ese periodo.');
});

it('exige fechas válidas y un periodo corto', function (string $desde, string $hasta, string $campo) {
    $this->actingAs($this->usuario);

    Livewire::test(DescargarVarios::class)->set('desde', $desde)->set('hasta', $hasta)
        ->assertHasErrors([$campo])->assertDontSee('Descargar ZIP')
        ->call('pedir')->assertHasErrors([$campo])->assertSet('confirmando', false);
})->with([
    'al revés' => ['2026-12-10', '2026-12-09', 'hasta'],
    'más de tres meses' => ['2026-09-14', '2026-12-15', 'hasta'],
    'sin fecha inicial' => ['', '2026-12-15', 'desde'],
    'fecha imposible' => ['2026-13-40', '2026-12-15', 'desde'],
]);

it('acepta exactamente tres meses', function () {
    $this->actingAs($this->usuario);
    Livewire::test(DescargarVarios::class)->set('desde', '2026-09-15')->assertHasNoErrors()->assertSee('Hay 2 certificados.');
});

it('sin la contraseña correcta no hay ZIP, y frena los intentos', function () {
    $this->actingAs($this->usuario);
    $pantalla = Livewire::test(DescargarVarios::class)->set('contrasena', 'password')->call('descargar');
    $this->get(route('portal.certificados-zip'))->assertRedirect(route('portal.inicio'));

    $pantalla->call('pedir');
    for ($i = 0; $i < 5; $i++) {
        $pantalla->set('contrasena', 'otra')->call('descargar')->assertSee('La contraseña no es correcta.');
    }
    $pantalla->set('contrasena', 'password')->call('descargar')->assertSee('Hizo muchos intentos');

    $this->get(route('portal.certificados-zip'))->assertRedirect(route('portal.inicio'));
    expect(DescargaCertificado::count())->toBe(0);
});

it('el permiso sirve una sola vez, vence y no pasa a otro usuario', function () {
    $this->actingAs($this->usuario);
    $confirmar = fn () => Livewire::test(DescargarVarios::class)->set('nuevos', false)->call('pedir')->set('contrasena', 'password')->call('descargar')->assertHasNoErrors();

    $confirmar();
    $this->get(route('portal.certificados-zip'))->assertOk();
    $this->get(route('portal.certificados-zip'))->assertRedirect(route('portal.inicio'));

    $confirmar();
    $this->travel(3)->minutes();
    $this->get(route('portal.certificados-zip'))->assertRedirect(route('portal.inicio'));

    $confirmar();
    $otro = User::factory()->create()->assignRole(Rol::Empresa->value);
    $otro->forceFill(['empresa_id' => $this->ajena->orden->empresa_convenio_id])->save();
    $this->actingAs($otro)->get(route('portal.certificados-zip'))->assertRedirect(route('portal.inicio'));

    expect(DescargaCertificado::count())->toBe(2);
});

it('un archivo alterado no entra, no cuenta como descargado y el ZIP lo avisa', function () {
    Storage::disk('local')->put(certificadoDe($this->voz)->ruta, 'alterado');
    $this->actingAs($this->usuario);

    $archivos = descargarZip(Livewire::test(DescargarVarios::class));

    expect(array_keys($archivos))->toEqualCanonicalizing([certificadoDe($this->tamiz)->nombreArchivo(), ArmarZipCertificados::NO_INCLUIDOS])
        ->and($archivos[ArmarZipCertificados::NO_INCLUIDOS])->toContain($this->voz->orden->numero)->not->toContain($this->voz->orden->paciente->primer_apellido)
        ->and(DescargaCertificado::pluck('documento_id')->all())->toBe([certificadoDe($this->tamiz)->id]);
});

it('no pasa del máximo por descarga', function () {
    config(['portal.certificados_por_descarga' => 1]);
    $this->actingAs($this->usuario);

    Livewire::test(DescargarVarios::class)->assertSee('Cada descarga puede traer hasta 1.')->call('pedir')->assertSet('confirmando', false);
});

it('no trae los «Sin validez» donde la configuración lo impide', function () {
    config(['portal.mostrar_sin_validez' => false]);
    $this->actingAs($this->usuario);

    Livewire::test(DescargarVarios::class)->assertSee('No hay certificados en ese periodo.');
});

it('solo lo usa un usuario ligado a una empresa', function () {
    $sinEmpresa = User::factory()->create()->assignRole(Rol::Empresa->value);
    $this->actingAs($sinEmpresa);
    Livewire::test(Certificados::class)->assertDontSee('Descargar varios');
    Livewire::test(DescargarVarios::class)->assertForbidden();
    $this->get(route('portal.certificados-zip'))->assertForbidden();

    $this->actingAs($this->profesional->usuario)->get(route('portal.certificados-zip'))->assertForbidden();
});
