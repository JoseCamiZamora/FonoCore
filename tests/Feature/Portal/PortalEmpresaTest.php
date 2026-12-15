<?php

use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\Rol;
use App\Enums\TipoDocumentoExamen;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Livewire\Examen\VerHistoria;
use App\Livewire\Portal\Certificados;
use App\Models\DescargaCertificado;
use App\Models\DocumentoExamen;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use App\Support\Documentos\ContenidoCertificado;
use App\Support\Documentos\DocumentosDeExamen;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * HC-F5-02: portal de empresa y corrección del certificado.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();
    $this->travelTo('2026-12-15 11:18:00');

    $this->profesional = profesionalConFirma();
    $this->doctora = $this->profesional->usuario;
    $this->examen = historiaCerrada('voz', $this->profesional, ['resultado_evaluacion' => 'normal', 'restricciones' => 'Ninguna especial']);
    $this->empresa = $this->examen->orden->empresaConvenio;
    $this->otraEmpresa = Empresa::factory()->create();
    $this->usuario = usuarioDeEmpresa($this->empresa);
    $this->documento = $this->examen->orden->paciente->numero_documento;
    $this->certificado = $this->examen->documentos()->where('tipo', TipoDocumentoExamen::Certificado)->sole();
});

function usuarioDeEmpresa(Empresa $empresa): User
{
    $usuario = User::factory()->create(['name' => 'Carlos Ruiz'])->assignRole(Rol::Empresa->value);
    $usuario->forceFill(['empresa_id' => $empresa->id])->save();

    return $usuario;
}

describe('qué ve cada empresa', function () {
    it('encuentra por el documento completo, con o sin puntos, los certificados que contrató', function () {
        $this->actingAs($this->usuario);

        Livewire::test(Certificados::class)
            ->assertSee($this->empresa->razon_social)
            ->assertDontSee($this->examen->orden->paciente->nombre_completo)
            ->set('documento', ' '.implode('.', str_split($this->documento, 3)).' ')
            ->call('buscar')
            ->assertSee($this->examen->orden->paciente->nombre_completo)
            ->assertSee(route('portal.certificado', $this->certificado))
            ->assertSee('Documento de prueba, sin validez.')
            ->set('documento', substr($this->documento, 0, -1))
            ->call('buscar')
            ->assertSee('No hay certificados para ese documento')
            ->set('documento', ' . ')
            ->call('buscar')
            ->assertHasErrors(['documento']);
    });

    it('no ve ni descarga lo de otra empresa, aunque sea la usuaria o la empresa actual del trabajador', function () {
        $this->examen->orden->forceFill(['empresa_usuaria_id' => $this->otraEmpresa->id])->saveQuietly();
        $this->examen->orden->paciente->forceFill(['empresa_id' => $this->otraEmpresa->id, 'es_independiente' => false])->saveQuietly();
        $this->actingAs(usuarioDeEmpresa($this->otraEmpresa));

        Livewire::test(Certificados::class)->set('documento', $this->documento)->call('buscar')
            ->assertSee('No hay certificados para ese documento')
            ->assertDontSee($this->examen->orden->paciente->nombre_completo);
        $this->get(route('portal.certificado', $this->certificado))->assertNotFound();

        expect(DocumentoExamen::count())->toBe(0)
            ->and(auth()->user()->can('descargarEnPortal', $this->certificado))->toBeFalse()
            ->and(DescargaCertificado::count())->toBe(0);
    });

    it('nunca alcanza la historia clínica, ni por el portal ni por la ruta interna', function () {
        $historia = $this->examen->documentos()->where('tipo', TipoDocumentoExamen::Historia)->sole();
        $this->actingAs($this->usuario);

        $this->get(route('portal.certificado', $historia))->assertNotFound();
        $this->get(route('hc.documento', $historia))->assertNotFound();
        $this->get(route('hc.documento', $this->certificado))->assertForbidden();
        $this->get(route('hc.ver', $this->examen))->assertForbidden();

        expect(DocumentoExamen::pluck('id')->all())->toBe([$this->certificado->id]);
    });

    it('los marcados «Sin validez» no salen donde la configuración lo impide', function () {
        config(['portal.mostrar_sin_validez' => false]);
        $this->actingAs($this->usuario);

        Livewire::test(Certificados::class)->set('documento', $this->documento)->call('buscar')->assertSee('No hay certificados para ese documento');
        $this->get(route('portal.certificado', $this->certificado))->assertNotFound();

        DB::table('documentos_examen')->where('id', $this->certificado->id)->update(['es_borrador' => false]);
        $this->get(route('portal.certificado', $this->certificado))->assertOk();
    });

    it('un usuario sin empresa no ve nada, y los demás roles no entran al portal', function () {
        $this->actingAs(User::factory()->create()->assignRole(Rol::Empresa->value));
        Livewire::test(Certificados::class)->assertSee('no está ligado a una empresa')
            ->set('documento', $this->documento)->call('buscar')->assertDontSee('Descargar PDF');
        $this->get(route('portal.certificado', $this->certificado))->assertForbidden();

        $this->actingAs($this->doctora)->get(route('portal.certificado', $this->certificado))->assertForbidden();
    });

    it('frena a quien busca muchos documentos seguidos', function () {
        config(['portal.busquedas_por_minuto' => 2]);
        $this->actingAs($this->usuario);

        Livewire::test(Certificados::class)->set('documento', '1')->call('buscar')->assertHasNoErrors()
            ->call('buscar')->assertHasNoErrors()
            ->set('documento', $this->documento)->call('buscar')->assertHasErrors(['documento'])
            ->assertDontSee('Descargar PDF');
    });
});

it('cada descarga queda registrada, no se puede cambiar y la profesional la ve', function () {
    $this->actingAs($this->usuario)->get(route('portal.certificado', $this->certificado))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="'.$this->certificado->nombreArchivo().'"');

    $descarga = DescargaCertificado::sole();
    expect($descarga->only('documento_id', 'usuario_id', 'empresa_id'))->toBe(['documento_id' => $this->certificado->id, 'usuario_id' => $this->usuario->id, 'empresa_id' => $this->empresa->id])
        ->and(fn () => $descarga->delete())->toThrow(LogicException::class)
        ->and(fn () => $descarga->update(['usuario_id' => 1]))->toThrow(LogicException::class);

    $this->actingAs($this->doctora);
    Livewire::test(VerHistoria::class, ['examen' => $this->examen])->assertSee('Última descarga de la empresa: 15/12/2026 11:18, Carlos Ruiz (versión 1).');
});

it('un archivo alterado no se entrega ni cuenta como descarga', function () {
    Storage::disk('local')->put($this->certificado->ruta, 'alterado');

    $this->actingAs($this->usuario)->get(route('portal.certificado', $this->certificado))->assertStatus(409);
    expect(DescargaCertificado::count())->toBe(0);
});

describe('corregir el certificado', function () {
    it('la nota genera otra versión, la empresa ve solo esa y la historia cerrada no cambia', function () {
        $respuestas = $this->examen->fresh()->respuestas;
        $this->actingAs($this->doctora);
        $this->travelTo('2026-12-16 09:00:00');

        Livewire::test(VerHistoria::class, ['examen' => $this->examen])
            ->set('corrigeCertificado', true)
            ->assertSet('certificadoResultado', 'normal')
            ->assertSet('certificadoRestricciones', 'Ninguna especial')
            ->set('motivo', 'Error al elegir')->set('texto', 'SECRETO de la nota')
            ->set('certificadoResultado', 'anormal')->set('certificadoRestricciones', ' Pausas de voz ')
            ->call('agregarNota')
            ->assertHasNoErrors()
            ->assertSet('corrigeCertificado', false)
            ->assertSee('Corrige el certificado.');

        $contenido = ContenidoCertificado::de($this->examen->fresh());
        expect($contenido)->toMatchArray(['resultado' => 'Anormal', 'restricciones' => 'Pausas de voz', 'corregido' => '16/12/2026'])
            ->and(json_encode($contenido, JSON_UNESCAPED_UNICODE))->not->toContain('SECRETO')->not->toContain('Error al elegir')
            ->and($this->examen->fresh()->respuestas)->toBe($respuestas)
            ->and($this->examen->documentos()->where('tipo', 'certificado')->pluck('version')->all())->toBe([2, 1])
            ->and($this->examen->notas()->sole()->audits()->sole()->new_values['certificado_resultado'])->toBe(DatoReservado::TEXTO);

        $nuevo = $this->examen->documentos()->where('tipo', 'certificado')->first();
        $this->actingAs($this->usuario);
        Livewire::test(Certificados::class)->set('documento', $this->documento)->call('buscar')
            ->assertSee('1 certificado')
            ->assertSee('Corregido el 16/12/2026')
            ->assertSee(route('portal.certificado', $nuevo))
            ->assertDontSee(route('portal.certificado', $this->certificado));
        $this->get(route('portal.certificado', $this->certificado))->assertNotFound();
        $this->get(route('portal.certificado', $nuevo))->assertOk();
    });

    it('mientras la corrección está en la cola, la empresa no recibe el equivocado', function () {
        Queue::fake([GenerarDocumentosExamenJob::class]);
        app(AgregarNotaAclaratoria::class)($this->examen, $this->doctora, 'Error', 'Texto', ['resultado' => 'anormal', 'restricciones' => null]);

        $this->actingAs($this->usuario)->get(route('portal.certificado', $this->certificado))->assertNotFound();
    });

    it('una nota que no lo corrige no toca el certificado', function () {
        app(AgregarNotaAclaratoria::class)($this->examen, $this->doctora, 'Digitación', 'Reposo');

        expect(DocumentosDeExamen::esperados($this->examen->fresh()))->toBe(['historia' => 2, 'certificado' => 1]);
        $this->actingAs($this->usuario)->get(route('portal.certificado', $this->certificado))->assertOk();
    });

    it('exige un resultado válido y una historia con certificado', function () {
        $corregir = fn (Examen $examen, ?string $resultado) => app(AgregarNotaAclaratoria::class)($examen, $this->doctora, 'Error', 'Texto', ['resultado' => $resultado, 'restricciones' => '']);

        expect(fn () => $corregir($this->examen, ''))->toThrow(ValidationException::class, 'Elija el resultado')
            ->and(fn () => $corregir($this->examen, 'regular'))->toThrow(ValidationException::class);

        DB::table('examenes')->where('id', $this->examen->id)->update(['plantilla_id' => DB::table('plantillas_examen')->where('tipo_examen_id', $this->examen->tipo_examen_id)->where('version', 1)->value('id')]);
        expect(fn () => $corregir($this->examen->fresh(), 'normal'))->toThrow(ValidationException::class, 'no tiene certificado')
            ->and($this->examen->notas()->count())->toBe(0)
            ->and(fn () => DB::transaction(fn () => DB::table('notas_aclaratorias')->insert(['examen_id' => $this->examen->id, 'usuario_id' => $this->doctora->id, 'motivo' => 'x', 'texto' => 'x', 'certificado_restricciones' => 'x'])))->toThrow(QueryException::class);
    });
});
