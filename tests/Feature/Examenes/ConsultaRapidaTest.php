<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Actions\Examenes\IniciarExamen;
use App\Actions\Examenes\PublicarPlantillas;
use App\Actions\Examenes\TraerHistoriaAnterior;
use App\Actions\Frases\GuardarFrase;
use App\Domain\Plantillas\Campo;
use App\Domain\Plantillas\Plantilla;
use App\Enums\EstadoExamen;
use App\Enums\Firmante;
use App\Enums\Rol;
use App\Enums\TipoTextoLegal;
use App\Livewire\Examen\FormularioExamen;
use App\Livewire\Examen\VerHistoria;
use App\Models\Catalogos\Remision;
use App\Models\Disponibilidad;
use App\Models\Examen;
use App\Models\FraseGuardada;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\TextoLegal;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use App\Support\Auditoria\PresentacionAuditoria;
use App\Support\Examenes\HistoriaAnterior;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TextosLegalesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * HC-F5-08: consulta más rápida (maqueta aprobada el 22 de diciembre de 2026).
 */

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-15 07:00:00');
    $this->doctora = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->profesional->forceFill(['firma_ruta' => 'firmas/prueba.png', 'firma_sha256' => str_repeat('a', 64)])->save();
    $this->paciente = Paciente::factory()->create();
    $this->actingAs($this->doctora);
});

/** Plantilla con antecedentes, trabajos, hallazgos y un resultado para el certificado. */
function definicionRapida(array $cambios = []): array
{
    $np = [['valor' => 'negativo', 'texto' => 'Negativo'], ['valor' => 'positivo', 'texto' => 'Positivo']];
    $na = [['valor' => 'normal', 'texto' => 'Normal'], ['valor' => 'anormal', 'texto' => 'Anormal']];
    $antecedente = fn (string $clave, string $etiqueta) => ['clave' => $clave, 'tipo' => 'opcion', 'etiqueta' => $etiqueta, 'opciones' => $np, 'estilo' => 'botones', 'obligatorio' => true];

    return ['clave' => 'tamiz', 'version' => 1, 'borrador' => false, 'secciones' => [
        ['clave' => 'antecedentes', 'titulo' => 'Antecedentes', 'bloques' => [['titulo' => 'Personales', 'campos' => [
            $antecedente('rinitis', $cambios['rinitis'] ?? 'Rinitis'), $antecedente('diabetes', 'Diabetes'), $antecedente('tinnitus', 'Tinnitus'), $antecedente('otro', 'Otro'),
            ['clave' => 'otro_cual', 'tipo' => 'texto', 'etiqueta' => '¿Cuál otro?', 'obligatorio' => true, 'si' => ['campo' => 'otro', 'valor' => 'positivo']],
            ['clave' => 'familiares', 'tipo' => 'texto_largo', 'etiqueta' => 'Familiares'],
        ]]]],
        ['clave' => 'examen', 'titulo' => 'Examen', 'bloques' => [
            ['titulo' => 'Trabajos', 'campos' => [['clave' => 'trabajos', 'tipo' => 'filas', 'etiqueta' => 'Trabajo', 'columnas' => [['clave' => 'empresa', 'tipo' => 'texto', 'etiqueta' => 'Empresa', 'obligatorio' => true]]]]],
            ['titulo' => 'Otoscopia', 'campos' => [
                ['clave' => 'derecho', 'tipo' => 'opcion', 'etiqueta' => 'Oído derecho', 'opciones' => $na, 'obligatorio' => true],
                ['clave' => 'izquierdo', 'tipo' => 'opcion', 'etiqueta' => 'Oído izquierdo', 'opciones' => $na, 'obligatorio' => true],
            ]],
            ['titulo' => 'Resultado', 'campos' => [
                ['clave' => 'resultado', 'tipo' => 'opcion', 'etiqueta' => 'Resultado', 'opciones' => $na, 'obligatorio' => true, 'certificado' => 'resultado', 'resultados' => ['normal' => 'normal', 'anormal' => 'anormal']],
                ['clave' => 'restricciones', 'tipo' => 'texto_largo', 'etiqueta' => 'Restricciones', 'max' => 60, 'certificado' => 'restricciones'],
            ]],
        ]],
    ]];
}

const RESPUESTAS_ANTERIORES = [
    'rinitis' => 'positivo', 'diabetes' => 'negativo', 'tinnitus' => 'negativo', 'otro' => 'positivo', 'otro_cual' => 'Migraña', 'familiares' => 'Niega',
    'trabajos' => [['empresa' => 'Acme']], 'derecho' => 'normal', 'izquierdo' => 'normal', 'resultado' => 'normal', 'restricciones' => 'Ninguna',
];

function historiaRapida(Paciente $paciente, Profesional $profesional, PlantillaExamen $plantilla, array $respuestas = [], EstadoExamen $estado = EstadoExamen::EnProceso): Examen
{
    $examen = Orden::factory()->for($paciente, 'paciente')->conTamiz()->create()->examenes()->sole();
    $examen->forceFill([
        'estado' => EstadoExamen::EnProceso, 'profesional_id' => $profesional->id, 'plantilla_id' => $plantilla->id, 'respuestas' => $respuestas,
        'iniciado_en' => now(),
    ])->save();

    if ($estado !== EstadoExamen::EnProceso) {
        $examen->forceFill(['estado' => $estado, 'encabezado' => [], 'cerrado_en' => $estado === EstadoExamen::Cerrado ? now()->subYear() : null])->save();
    }

    return $examen->fresh();
}

describe('traer de la última historia', function () {
    beforeEach(function () {
        $this->plantilla = PlantillaExamen::factory()->create(['definicion' => definicionRapida()]);
        $this->anterior = historiaRapida($this->paciente, $this->profesional, $this->plantilla, RESPUESTAS_ANTERIORES, EstadoExamen::Cerrado);
        $this->examen = historiaRapida($this->paciente, $this->profesional, $this->plantilla);
        $this->abrir = fn () => Livewire::test(FormularioExamen::class, ['examen' => $this->examen->fresh()]);
    });

    it('trae solo antecedentes y trabajos, por confirmar, sin tocar la anterior', function () {
        ($this->abrir)()
            ->assertSee('Tiene una historia de')
            ->call('traerHistoriaAnterior')
            ->assertReturned(true)
            ->assertHasNoErrors()
            ->assertSee('Faltan 6 respuestas por confirmar')
            ->assertSee('Confirmar los 2 negativos')
            ->assertDontSee('Marcar los demás como Negativo');

        $examen = $this->examen->fresh();
        expect(array_keys($examen->respuestas))->toEqualCanonicalizing(['rinitis', 'diabetes', 'tinnitus', 'otro', 'otro_cual', 'familiares', 'trabajos'])
            ->and($examen->por_confirmar)->toEqualCanonicalizing(array_keys($examen->respuestas))
            ->and($examen->traido_de_id)->toBe($this->anterior->id)
            ->and($this->anterior->fresh()->respuestas)->toEqual(RESPUESTAS_ANTERIORES)
            ->and(json_encode($examen->audits()->latest('id')->first()->new_values))->toContain(DatoReservado::TEXTO)->not->toContain('tinnitus');
    });

    it('no cambia lo que ya respondió', function () {
        ($this->abrir)()->set('respuestas.rinitis', 'negativo')->call('traerHistoriaAnterior');

        expect($this->examen->fresh())
            ->respuestas->rinitis->toBe('negativo')
            ->por_confirmar->not->toContain('rinitis');
    });

    it('confirma los negativos en grupo y cada positivo uno por uno', function () {
        $pantalla = ($this->abrir)()->call('traerHistoriaAnterior')->call('confirmarNegativos', 'antecedentes', 0);
        expect($this->examen->fresh()->por_confirmar)->toEqualCanonicalizing(['rinitis', 'otro', 'otro_cual', 'familiares', 'trabajos']);

        $pantalla->call('confirmar', 'rinitis');
        expect($this->examen->fresh()->por_confirmar)->not->toContain('rinitis')
            ->and($this->examen->fresh()->respuestas['rinitis'])->toBe('positivo');
    });

    it('cambiar una respuesta la confirma; corregir una fila no confirma las demás', function () {
        ($this->abrir)()->call('traerHistoriaAnterior')
            ->set('respuestas.diabetes', 'positivo')
            ->set('respuestas.trabajos.0.empresa', 'Otra')
            ->call('guardar');

        expect($this->examen->fresh()->por_confirmar)->not->toContain('diabetes')->toContain('trabajos', 'tinnitus');
    });

    it('no deja cerrar mientras falte confirmar, y al cerrar no queda nada pendiente', function () {
        $pantalla = ($this->abrir)()->call('traerHistoriaAnterior')
            ->set('respuestas.derecho', 'normal')->set('respuestas.izquierdo', 'normal')->set('respuestas.resultado', 'normal')
            ->call('irA', FormularioExamen::REVISAR)
            ->assertSee('Falta confirmar: «Rinitis».')
            ->assertSee('(por confirmar)')
            ->call('cerrar')
            ->assertHasErrors('respuestas.rinitis');
        expect($this->examen->fresh()->estado)->toBe(EstadoExamen::EnProceso);

        foreach ($this->examen->fresh()->por_confirmar as $clave) {
            $pantalla->call('confirmar', $clave);
        }
        $pantalla->call('cerrar')->assertHasNoErrors()->assertRedirect(route('hc.ver', $this->examen));

        expect($this->examen->fresh())->estado->toBe(EstadoExamen::Cerrado)->por_confirmar->toBeNull();
    });

    it('lo que ya no aplica no impide cerrar', function () {
        $pantalla = ($this->abrir)()->call('traerHistoriaAnterior')->set('respuestas.otro', 'negativo');
        foreach (['rinitis', 'diabetes', 'tinnitus', 'familiares', 'trabajos'] as $clave) {
            $pantalla->call('confirmar', $clave);
        }
        $pantalla->set('respuestas.derecho', 'normal')->set('respuestas.izquierdo', 'normal')->set('respuestas.resultado', 'normal')
            ->call('cerrar')->assertHasNoErrors();

        expect($this->examen->fresh()->respuestas)->not->toHaveKey('otro_cual');
    });

    it('la Acción y la base tampoco dejan cerrar, y desde fuera no se agrega nada por confirmar', function () {
        $completas = ['derecho' => 'normal', 'izquierdo' => 'normal', 'resultado' => 'normal'];
        $examen = app(TraerHistoriaAnterior::class)($this->examen, 0);

        expect(fn () => app(CerrarExamen::class)($examen, $completas + $examen->respuestas, 1))->toThrow(ValidationException::class, 'Falta confirmar');

        app(GuardarBorrador::class)($examen, $examen->respuestas, 1, [], ['rinitis', 'derecho']);
        expect($this->examen->fresh()->por_confirmar)->toBe(['rinitis'])
            ->and(fn () => DB::transaction(fn () => DB::table('examenes')->where('id', $this->examen->id)->update(['estado' => 'cerrado', 'encabezado' => '[]', 'cerrado_en' => now()])))->toThrow(QueryException::class, 'por_confirmar');
    });

    it('quita lo que falta confirmar y conserva lo confirmado', function () {
        ($this->abrir)()->call('traerHistoriaAnterior')->call('confirmar', 'rinitis')->call('quitarLoTraido')->assertSee('Traer de esa historia');

        expect($this->examen->fresh())->respuestas->toBe(['rinitis' => 'positivo'])->por_confirmar->toBeNull();
    });

    it('no trae una pregunta que cambió de redacción', function () {
        $nueva = PlantillaExamen::factory()->create(['version' => 2, 'definicion' => ['version' => 2] + definicionRapida(['rinitis' => 'Rinitis en el último año'])]);
        $examen = historiaRapida($this->paciente, $this->profesional, $nueva);

        expect(app(TraerHistoriaAnterior::class)($examen, 0)->respuestas)->not->toHaveKey('rinitis')->toHaveKey('diabetes');
    });

    it('usa la última cerrada del mismo paciente y avisa si tiene notas aclaratorias', function () {
        $reciente = historiaRapida($this->paciente, $this->profesional, $this->plantilla, ['diabetes' => 'positivo'], EstadoExamen::EnProceso);
        $reciente->forceFill(['estado' => EstadoExamen::Cerrado, 'encabezado' => [], 'cerrado_en' => now()->subDay()])->save();
        historiaRapida(Paciente::factory()->create(), $this->profesional, $this->plantilla, RESPUESTAS_ANTERIORES, EstadoExamen::Cerrado);
        historiaRapida($this->paciente, $this->profesional, $this->plantilla, RESPUESTAS_ANTERIORES, EstadoExamen::Cancelado);

        expect(HistoriaAnterior::de($this->examen)?->id)->toBe($reciente->id);

        ($this->abrir)()->assertDontSee('tiene notas aclaratorias');
        app(AgregarNotaAclaratoria::class)($reciente->fresh(), $this->doctora, 'Error', 'No tiene diabetes');
        ($this->abrir)()->assertSee('tiene notas aclaratorias');
    });

    it('no se ofrece ni se trae si el paciente no tiene otra historia', function () {
        $examen = historiaRapida(Paciente::factory()->create(), $this->profesional, $this->plantilla);

        Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->assertDontSee('Traer de esa historia')
            ->call('traerHistoriaAnterior')
            ->assertHasErrors('examen');
        expect($examen->fresh()->respuestas)->toBe([]);
    });
});

describe('marcar los demás como Normal', function () {
    beforeEach(function () {
        $this->examen = historiaRapida($this->paciente, $this->profesional, PlantillaExamen::factory()->create(['definicion' => definicionRapida()]));
        $this->pantalla = Livewire::test(FormularioExamen::class, ['examen' => $this->examen])->call('irA', 'examen');
    });

    it('marca solo lo vacío del bloque, y se deshace', function () {
        $this->pantalla->assertSee('Marcar los demás como Normal')
            ->set('respuestas.derecho', 'anormal')
            ->call('marcarNormales', 'examen', 1)
            ->assertSee('Marcados como Normal: Oído izquierdo.');
        expect($this->examen->fresh()->respuestas)->toEqual(['derecho' => 'anormal', 'izquierdo' => 'normal']);

        $this->pantalla->call('deshacerNormales');
        expect($this->examen->fresh()->respuestas)->toEqual(['derecho' => 'anormal']);
    });

    it('nunca marca el resultado que ve la empresa', function () {
        $this->pantalla->call('marcarNormales', 'examen', 2)->call('marcarNormales', 'inventada', 9)->assertOk();
        expect($this->examen->fresh()->respuestas)->toBe([]);
    });
});

it('en las plantillas reales, Normal y lo que se trae cubren solo lo aprobado', function (string $archivo, array $hallazgos, array $fuera) {
    $plantilla = Plantilla::desde(json_decode((string) file_get_contents(base_path($archivo)), true));
    $claves = fn (array $campos) => array_values(array_map(fn (Campo $c) => $c->clave, $campos));
    $traen = $claves($plantilla->camposQueSeTraen());

    expect($claves(array_filter($plantilla->campos, fn (Campo $c) => $c->esHallazgo())))->toBe($hallazgos)
        ->and($traen)->toContain('trabajos_anteriores', 'antecedentes_familiares', 'personal_otro_cual')
        ->and(array_intersect($traen, $fuera))->toBe([])
        ->and(array_intersect($traen, $hallazgos))->toBe([]);
})->with([
    'tamiz' => ['plantillas/tamiz/v5.json', ['otoscopia_derecho', 'otoscopia_izquierdo'], ['restricciones', 'otras_recomendaciones', 'reposo_horas']],
    'voz' => ['plantillas/voz/v4.json', ['organo_labios', 'organo_lengua', 'organo_dientes', 'organo_paladar_duro', 'organo_paladar_blando', 'organo_maxilar', 'organo_musculos_de_la_cara', 'organo_musculos_del_cuello'], ['restricciones', 'sintomas_descripcion', 'frecuencia_respiratoria']],
]);

describe('frases guardadas', function () {
    beforeEach(function () {
        $this->examen = historiaRapida($this->paciente, $this->profesional, PlantillaExamen::factory()->create(['definicion' => definicionRapida()]));
        $this->pantalla = Livewire::test(FormularioExamen::class, ['examen' => $this->examen])->call('irA', 'examen');
    });

    it('guarda lo escrito, lo inserta y lo elimina sin cambiar la historia', function () {
        $this->pantalla->set('respuestas.restricciones', ' Usar protección ')
            ->call('alternarFrases', 'restricciones')
            ->assertSee('Todavía no tiene frases')
            ->call('guardarFrase')->assertSee('Frase guardada.')
            ->call('guardarFrase')->assertSee('Ya tiene esa frase guardada.');

        $frase = FraseGuardada::sole();
        expect($frase)->texto->toBe('Usar protección')->campo->toBe('restricciones')->profesional_id->toBe($this->profesional->id);

        $this->pantalla->set('respuestas.restricciones', 'Pausas')->call('insertarFrase', $frase->id)->assertSet('respuestas.restricciones', "Pausas\nUsar protección");
        $this->pantalla->call('eliminarFrase', $frase->id);

        expect(FraseGuardada::count())->toBe(0)
            ->and($this->examen->fresh()->respuestas['restricciones'])->toBe("Pausas\nUsar protección")
            ->and(json_encode($frase->audits()->get()->toArray()))->not->toContain('Usar protecci')
            ->and(PresentacionAuditoria::clasesDe('historias'))->toContain(FraseGuardada::class);
    });

    it('no inserta si no cabe en el campo', function () {
        $frase = app(GuardarFrase::class)($this->profesional, 'restricciones', str_repeat('a', 50));

        $this->pantalla->set('respuestas.restricciones', str_repeat('b', 20))->call('alternarFrases', 'restricciones')->call('insertarFrase', $frase->id)
            ->assertSee('No cabe')->assertSet('respuestas.restricciones', str_repeat('b', 20));
    });

    it('cada profesional ve, usa y borra solo las suyas', function () {
        $otra = Profesional::factory()->create();
        $ajena = app(GuardarFrase::class)($otra, 'restricciones', 'Frase de otra');

        $this->pantalla->call('alternarFrases', 'restricciones')->assertDontSee('Frase de otra')
            ->call('insertarFrase', $ajena->id)->assertSet('respuestas.restricciones', null)
            ->call('eliminarFrase', $ajena->id)->assertForbidden();

        expect(FraseGuardada::count())->toBe(1)
            ->and(User::factory()->create()->assignRole(Rol::Registrador->value)->can('viewAny', FraseGuardada::class))->toBeFalse()
            ->and(User::factory()->create()->assignRole(Rol::SuperAdmin->value)->can('view', $ajena))->toBeFalse();
    });

    it('tiene un tope por campo y no se abre donde no hay texto largo', function () {
        foreach (range(1, FraseGuardada::MAX_POR_CAMPO) as $n) {
            FraseGuardada::withoutAuditing(fn () => app(GuardarFrase::class)($this->profesional, 'restricciones', "Frase {$n}"));
        }

        expect(fn () => app(GuardarFrase::class)($this->profesional, 'restricciones', 'Una más'))->toThrow(ValidationException::class, 'Elimine una')
            ->and(fn () => app(GuardarFrase::class)($this->profesional, 'otras', ' '))->toThrow(ValidationException::class, 'Escriba primero');
        $this->pantalla->call('alternarFrases', 'derecho')->assertSet('frasesEn', null)->call('alternarFrases', 'remision:1')->assertSet('frasesEn', null);
    });
});

it('inserta una frase en el motivo de una remisión de Voz', function () {
    $this->seed(CatalogosBaseSeeder::class);
    app(PublicarPlantillas::class)();
    $voz = OrdenFactory::tipoExamen('voz');
    $examen = Orden::factory()->conTamiz()->create()->examenes()->sole();
    $examen->forceFill(['tipo_examen_id' => $voz->id, 'estado' => EstadoExamen::EnProceso, 'profesional_id' => $this->profesional->id, 'plantilla_id' => PlantillaExamen::vigente($voz->id)?->id, 'respuestas' => [], 'iniciado_en' => now()])->save();
    $remision = Remision::where('codigo', 'voz_otorrino')->sole();
    $frase = app(GuardarFrase::class)($this->profesional, FraseGuardada::MOTIVO_REMISION, 'Disfonía persistente');

    Livewire::test(FormularioExamen::class, ['examen' => $examen->fresh()])
        ->call('irA', array_key_last($examen->fresh()->plantilla->plantilla()->secciones))
        ->set("remisiones.{$remision->id}.marcada", true)
        ->call('alternarFrases', "remision:{$remision->id}")
        ->assertSee('Disfonía persistente')
        ->call('insertarFrase', $frase->id)
        ->assertSet("remisiones.{$remision->id}.motivo", 'Disfonía persistente');

    expect($examen->fresh()->remisiones()->sole()->motivo)->toBe('Disfonía persistente');
});

describe('al cerrar, qué sigue', function () {
    beforeEach(function () {
        PlantillaExamen::factory()->create(['definicion' => definicionRapida()]);
        PlantillaExamen::factory()->create(['definicion' => ['clave' => 'voz'] + definicionRapida(), 'tipo_examen_id' => OrdenFactory::tipoExamen('voz')->id]);
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-15')->create();

        $this->agendar = function (string $hora, string $nombre, bool $conVoz = false, bool $firmada = true): Orden {
            $orden = Orden::factory()->for(Paciente::factory()->create(['primer_nombre' => $nombre]), 'paciente')->conTamiz()->create();
            if ($conVoz) {
                $tamiz = $orden->examenes()->sole();
                $orden->examenes()->create(['tipo_examen_id' => OrdenFactory::tipoExamen('voz')->id, 'enfasis_id' => $tamiz->enfasis_id]);
            }
            app(AgendarExamenes::class)($orden, $orden->examenes()->pluck('id')->all(), $this->profesional, CarbonImmutable::parse("2026-12-15 {$hora}"));
            if ($firmada) {
                firmarOrdenRapida($orden, $this->doctora);
            }

            return $orden;
        };
        $this->cerrarTamiz = function (Orden $orden) {
            $examen = app(IniciarExamen::class)($orden->examenes()->orderBy('id')->firstOrFail(), $this->profesional);
            Livewire::test(FormularioExamen::class, ['examen' => $examen])->set('respuestas', RESPUESTAS_ANTERIORES)->call('cerrar')->assertHasNoErrors();

            return $examen->fresh();
        };
    });

    it('ofrece primero el otro examen de la cita y luego la próxima cita', function () {
        $orden = ($this->agendar)('08:00', 'Laura', conVoz: true);
        ($this->agendar)('09:20', 'Carlos');
        $cerrado = ($this->cerrarTamiz)($orden);
        $voz = $orden->examenes()->orderByDesc('id')->firstOrFail();

        Livewire::test(VerHistoria::class, ['examen' => $cerrado])
            ->assertSeeInOrder(['Sigue en esta misma cita', 'Laura', 'Abrir Voz', 'Después, a las 09:20', 'Carlos'])
            ->call('abrirHistoria', $voz->cita_id, $voz->id)
            ->assertRedirect(route('hc.diligenciar', $voz));
    });

    it('avisa si a la que sigue le falta la firma', function () {
        $orden = ($this->agendar)('08:00', 'Laura');
        ($this->agendar)('09:20', 'Carlos', firmada: false);

        Livewire::test(VerHistoria::class, ['examen' => ($this->cerrarTamiz)($orden)])
            ->assertSeeInOrder(['Sigue, a las 09:20', 'Carlos', 'Falta la firma del consentimiento', 'Firmar']);
    });

    it('dice que no quedan citas, y no sale al consultar la historia después', function () {
        $cerrado = ($this->cerrarTamiz)(($this->agendar)('08:00', 'Laura'));

        Livewire::test(VerHistoria::class, ['examen' => $cerrado])->assertSee('No quedan más citas hoy');
        session()->forget('recien_cerrada');
        Livewire::test(VerHistoria::class, ['examen' => $cerrado])->assertDontSee('No quedan más citas hoy');
    });
});

function firmarOrdenRapida(Orden $orden, User $quien): void
{
    test()->seed(TextosLegalesSeeder::class);
    foreach (TipoTextoLegal::cases() as $tipo) {
        $orden->consentimientos()->create([
            'tipo' => $tipo, 'texto_legal_id' => TextoLegal::vigente($tipo)?->id, 'firmante' => Firmante::Paciente,
            'firmante_nombre' => 'Laura Prueba', 'firmante_documento' => '1', 'firma_ruta' => 'x.png',
            'firma_sha256' => str_repeat('b', 64), 'firmado_en' => now(), 'registrado_por' => $quien->id,
        ]);
    }
}
