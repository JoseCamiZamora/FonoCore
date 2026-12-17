<?php

use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Livewire\Examen\FormularioExamen;
use App\Livewire\Examen\VerHistoria;
use App\Models\AudiometriaBase;
use App\Models\Equipo;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\SugerenciaClinica;
use App\Models\UmbralAudiometria;
use App\Models\User;
use App\Support\Auditoria\DatoReservado;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * HC-F3-03: audiómetro, umbrales, cálculos, sugerencias y audiometría base en la historia de Tamiz. Los cortes son
 * los simulados de config/clinico.php: aquí se prueba cómo la historia usa los cálculos, no los cálculos mismos
 * (esos están en CasosAudiometriaTest).
 */

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00');

    $this->doctora = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $this->profesional = Profesional::factory()->for($this->doctora, 'usuario')->create();
    $this->profesional->forceFill(['firma_ruta' => 'firmas/prueba.png', 'firma_sha256' => str_repeat('a', 64)])->save();

    $this->paciente = Paciente::factory()->create(['fecha_nacimiento' => '1990-05-14']);
    $this->plantilla = PlantillaExamen::factory()->conAudiometria()->create();
    $this->vigente = Equipo::create(['nombre' => 'Audiómetro 1', 'serie' => 'A-1', 'calibrado_en' => '2026-02-10', 'vence_en' => '2027-02-10']);
    $this->vencido = Equipo::create(['nombre' => 'Audiómetro 2', 'serie' => 'B-2', 'calibrado_en' => '2025-09-30', 'vence_en' => '2026-09-30']);
});

/** Historia de Tamiz abierta hoy por la profesional, sin pasar por la agenda (eso lo prueba HistoriaClinicaTest). */
function historiaAudiometria(Paciente $paciente, Profesional $profesional, PlantillaExamen $plantilla): Examen
{
    $examen = Orden::factory()->for($paciente, 'paciente')->conTamiz()->create()->examenes()->sole();
    $examen->forceFill([
        'estado' => EstadoExamen::EnProceso, 'profesional_id' => $profesional->id, 'plantilla_id' => $plantilla->id,
        'respuestas' => [], 'iniciado_en' => now(),
    ])->save();

    return $examen->fresh();
}

/**
 * Celdas de la pantalla para 250, 500, 1000, 2000, 3000, 4000, 6000 y 8000 Hz. "NR" es no respuesta; "E25",
 * 25 dB enmascarado.
 *
 * @param  list<int|string>  $derecho
 * @param  list<int|string>|null  $izquierdo  Igual al derecho si no se da
 * @return array<string, array<int, array{db: string, modo: string}>>
 */
function celdas(array $derecho, ?array $izquierdo = null): array
{
    $frecuencias = [250, 500, 1000, 2000, 3000, 4000, 6000, 8000];
    $oido = fn (array $valores) => array_combine($frecuencias, array_map(fn ($v) => match (true) {
        $v === 'NR' => ['db' => '', 'modo' => 'no_respuesta'],
        is_string($v) && str_starts_with($v, 'E') => ['db' => substr($v, 1), 'modo' => 'enmascarado'],
        default => ['db' => (string) $v, 'modo' => 'normal'],
    }, $valores));

    return ['derecho' => $oido($derecho), 'izquierdo' => $oido($izquierdo ?? $derecho)];
}

/** Respuestas completas; las de clasificación, las que sugiere el sistema con audición normal y sin base. */
function respuestasAudiometria(array $cambios = []): array
{
    return [
        'reposo' => 14, 'nueva_base' => 'si', 'oido_derecho' => 'normal', 'oido_izquierdo' => 'normal',
        'interpretacion' => 'normal_bilateral', 'comparacion' => 'no_se_compara', ...$cambios,
    ];
}

function cerrarAudiometria(Examen $examen, array $celdas, array $respuestas = [], ?int $equipo = null): Examen
{
    return app(CerrarExamen::class)($examen, respuestasAudiometria($respuestas), $examen->revision, ['equipo_id' => $equipo ?? Equipo::first()?->id, 'umbrales' => $celdas]);
}

describe('borrador', function () {
    it('guarda el audiómetro y los umbrales; los mal escritos no se guardan y se dicen', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $celdas = celdas([10, 15, 'E20', 'NR', '', 33, 200, 'x']);

        ['examen' => $guardado, 'errores' => $errores] = app(GuardarBorrador::class)($examen, ['reposo' => 12], 0, ['equipo_id' => (string) $this->vigente->id, 'umbrales' => $celdas]);

        expect($guardado->revision)->toBe(1)
            ->and($guardado->fresh()->equipo_id)->toBe($this->vigente->id)
            ->and(array_keys($errores))->toBe([
                'umbrales.derecho.4000', 'umbrales.derecho.6000', 'umbrales.derecho.8000',
                'umbrales.izquierdo.4000', 'umbrales.izquierdo.6000', 'umbrales.izquierdo.8000',
            ])
            ->and($errores['umbrales.derecho.4000'][0])->toContain('de -10 a 120, de 5 en 5');

        $fila = fn (int $f) => UmbralAudiometria::where(['examen_id' => $examen->id, 'oido' => 'derecho', 'frecuencia' => $f])->first();
        expect(UmbralAudiometria::where('examen_id', $examen->id)->count())->toBe(8)
            ->and($fila(1000)->only('db', 'enmascarado', 'no_respuesta', 'via'))->toBe(['db' => 20, 'enmascarado' => true, 'no_respuesta' => false, 'via' => 'aerea'])
            ->and($fila(2000)->only('db', 'no_respuesta'))->toBe(['db' => null, 'no_respuesta' => true])
            ->and($fila(3000))->toBeNull();
    });

    it('no escribe si nada cambió, y borra el umbral que se vacía', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $celdas = celdas([10, 10, 10, 10, 10, 10, 10, 10]);
        $guardar = fn (array $c, int $revision) => app(GuardarBorrador::class)($examen, [], $revision, ['equipo_id' => null, 'umbrales' => $c])['examen'];

        expect($guardar($celdas, 0)->revision)->toBe(1)
            ->and($guardar($celdas, 1)->revision)->toBe(1);

        $celdas['izquierdo'][8000]['db'] = '';
        expect($guardar($celdas, 1)->revision)->toBe(2)
            ->and(UmbralAudiometria::where('examen_id', $examen->id)->count())->toBe(15);
    });

    it('no deja elegir un audiómetro inactivo, pero conserva el que ya tenía', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $examen->forceFill(['equipo_id' => $this->vencido->id])->save();
        $this->vencido->forceFill(['activo' => false])->save();
        $otro = Equipo::create(['nombre' => 'Viejo', 'serie' => 'C-3', 'calibrado_en' => '2026-01-01', 'vence_en' => '2027-01-01']);
        $otro->forceFill(['activo' => false])->save();

        $guardar = fn (mixed $equipo) => app(GuardarBorrador::class)($examen, [], $examen->fresh()->revision, ['equipo_id' => $equipo, 'umbrales' => []]);

        expect($guardar($this->vencido->id)['errores'])->toBe([])
            ->and($guardar($otro->id)['errores'])->toBe(['equipo_id' => ['Ese audiómetro ya no está disponible. Elija otro.']])
            ->and($examen->fresh()->equipo_id)->toBe($this->vencido->id);
    });
});

describe('cierre', function () {
    it('exige el audiómetro y todos los umbrales', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $celdas = celdas([10, 10, 10, 10, 10, 10, 10, '']);

        try {
            app(CerrarExamen::class)($examen, respuestasAudiometria(), 0, ['equipo_id' => '', 'umbrales' => $celdas]);
            $this->fail('Cerró sin audiómetro ni todos los umbrales.');
        } catch (ValidationException $e) {
            expect($e->errors())->toBe([
                'equipo_id' => ['Falta elegir el audiómetro.'],
                'umbrales.derecho.8000' => ['Falta el umbral: Oído derecho, 8000 Hz.'],
                'umbrales.izquierdo.8000' => ['Falta el umbral: Oído izquierdo, 8000 Hz.'],
            ]);
        }

        expect($examen->fresh()->estado)->toBe(EstadoExamen::EnProceso)
            ->and(UmbralAudiometria::count())->toBe(0);
    });

    it('guarda los cálculos, lo sugerido frente a lo elegido y la calibración vencida', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        // Oído izquierdo con descenso en 4000 Hz: la profesional elige "Hipoacusia" en vez de lo sugerido.
        $celdas = celdas([10, 10, 10, 10, 10, 10, 10, 10], [10, 10, 10, 10, 15, 40, 20, 10]);

        cerrarAudiometria($examen, $celdas, ['oido_izquierdo' => 'hipoacusia', 'interpretacion' => 'descenso_unilateral'], $this->vencido->id);
        $cerrado = $examen->fresh();

        expect($cerrado->estado)->toBe(EstadoExamen::Cerrado)
            ->and($cerrado->calculos['simulados'])->toBeTrue()
            ->and($cerrado->calculos['oidos']['derecho']['pta'])->toBe(10)
            ->and($cerrado->calculos['oidos']['izquierdo']['larsen']['grado'])->toBe('Grado I')
            ->and($cerrado->calculos['base'])->toBeNull();

        $sugerencias = $cerrado->sugerencias->keyBy('regla');
        expect($sugerencias->keys()->all())->toBe(['nueva_base', 'clasificacion_derecho', 'clasificacion_izquierdo', 'interpretacion', 'comparacion_base'])
            ->and($sugerencias['clasificacion_izquierdo']->only('sugerido', 'elegido'))->toBe(['sugerido' => 'normal_zona_lenguaje_con_descensos', 'elegido' => 'hipoacusia'])
            ->and($sugerencias['clasificacion_izquierdo']->cambio())->toBeTrue()
            ->and($sugerencias['clasificacion_derecho']->cambio())->toBeFalse()
            ->and($sugerencias['interpretacion']->sugerido)->toBe('descenso_unilateral')
            ->and($sugerencias['comparacion_base']->sugerido)->toBe('no_se_compara')
            ->and($sugerencias['nueva_base']->sugerido)->toBe('si')
            ->and($sugerencias->every(fn (SugerenciaClinica $s) => $s->parametros_simulados))->toBeTrue();

        $equipo = collect($cerrado->encabezado)->firstWhere('titulo', 'Equipo');
        expect(collect($equipo['datos'])->pluck('valor', 'etiqueta')->all())->toBe([
            'Audiómetro' => 'Audiómetro 2 · serie B-2',
            'Calibración' => '30/09/2025, vence el 30/09/2026',
            'Aviso' => 'La calibración estaba vencida el día del examen.',
        ]);

        // Recalibrar el equipo después no cambia la historia cerrada.
        $this->vencido->update(['calibrado_en' => '2026-12-14', 'vence_en' => '2027-12-14']);
        expect(collect($examen->fresh()->encabezado)->firstWhere('titulo', 'Equipo')['datos'][2]['valor'])->toBe('La calibración estaba vencida el día del examen.');
    });

    it('sin la calibración vencida no hay aviso', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($examen, celdas([10, 10, 10, 10, 10, 10, 10, 10]), [], $this->vigente->id);

        expect(collect(collect($examen->fresh()->encabezado)->firstWhere('titulo', 'Equipo')['datos'])->pluck('etiqueta')->all())->toBe(['Audiómetro', 'Calibración']);
    });

    it('lo de una historia cerrada no cambia ni se borra', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($examen, celdas([10, 10, 10, 10, 10, 10, 10, 10]));

        $umbral = UmbralAudiometria::where('examen_id', $examen->id)->first();
        expect(fn () => $umbral->update(['db' => 50]))->toThrow(LogicException::class)
            ->and(fn () => $umbral->delete())->toThrow(LogicException::class)
            ->and(fn () => $examen->fresh()->umbrales()->create(['oido' => 'derecho', 'frecuencia' => 125, 'db' => 10]))->toThrow(LogicException::class)
            ->and(fn () => SugerenciaClinica::first()->update(['elegido' => 'x']))->toThrow(LogicException::class)
            ->and(fn () => AudiometriaBase::first()->delete())->toThrow(LogicException::class);
    });

    it('los umbrales y las sugerencias se auditan sin mostrar el dato', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);
        cerrarAudiometria($examen, celdas([10, 10, 10, 10, 10, 10, 10, 10]));

        $umbral = DB::table('auditoria')->where('auditable_type', UmbralAudiometria::class)->first();
        $sugerencia = DB::table('auditoria')->where('auditable_type', SugerenciaClinica::class)->first();

        expect(json_decode($umbral->new_values, true)['db'])->toBe(DatoReservado::TEXTO)
            ->and(json_decode($sugerencia->new_values, true)['sugerido'])->toBe(DatoReservado::TEXTO)
            ->and(json_decode(DB::table('auditoria')->where('auditable_type', Examen::class)->latest('id')->value('new_values'), true)['calculos'])->toBe(DatoReservado::TEXTO);
    });
});

describe('audiometría base y CUAT / CUAP', function () {
    it('la primera queda como base; un cambio sugiere CUAT; la confirmación sugiere CUAP y pasa a ser la base', function () {
        $normal = celdas([10, 10, 10, 10, 10, 10, 10, 10]);
        $conCambio = celdas([10, 10, 10, 10, 10, 30, 10, 10], [10, 10, 10, 10, 10, 10, 10, 10]);

        $primera = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($primera, $normal);
        $base = AudiometriaBase::vigenteDe($this->paciente->id);
        expect($base?->examen_id)->toBe($primera->id);

        $this->travel(1)->days();
        $segunda = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($segunda, $conCambio, ['nueva_base' => 'no', 'comparacion' => 'cuat', 'interpretacion' => 'descenso_unilateral', 'oido_derecho' => 'normal_zona_lenguaje_con_descensos']);
        $sugeridas = $segunda->fresh()->sugerencias->pluck('sugerido', 'regla');

        expect($sugeridas['comparacion_base'])->toBe('cuat')
            ->and($sugeridas['nueva_base'])->toBe('no')
            ->and($segunda->fresh()->calculos['cambios'])->toEqual([['oido' => 'derecho', 'frecuencia' => 4000, 'base' => 10, 'diferencia' => 20, 'no_respuesta' => false]])
            ->and($segunda->fresh()->calculos['base']['examen_id'])->toBe($primera->id)
            ->and(AudiometriaBase::vigenteDe($this->paciente->id)?->id)->toBe($base->id);

        $this->travel(30)->days();
        $tercera = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($tercera, $conCambio, ['comparacion' => 'cuap', 'interpretacion' => 'descenso_unilateral', 'oido_derecho' => 'normal_zona_lenguaje_con_descensos']);
        $sugeridas = $tercera->fresh()->sugerencias->pluck('sugerido', 'regla');

        expect($sugeridas['comparacion_base'])->toBe('cuap')
            ->and($sugeridas['nueva_base'])->toBe('si')
            ->and($tercera->fresh()->calculos['confirma'])->toEqual(['examen_id' => $segunda->id, 'fecha' => '15/12/2026']);

        $nueva = AudiometriaBase::vigenteDe($this->paciente->id);
        expect($nueva?->examen_id)->toBe($tercera->id)
            ->and($base->fresh()->only('vigente', 'reemplazada_por_id'))->toBe(['vigente' => false, 'reemplazada_por_id' => $nueva->id])
            ->and($base->fresh()->reemplazada_en->equalTo($tercera->fresh()->cerrado_en))->toBeTrue();

        // Después de la nueva base, otra audiometría con los mismos umbrales ya no tiene cambios.
        $this->travel(1)->days();
        $cuarta = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($cuarta, $conCambio, ['nueva_base' => 'no', 'comparacion' => 'sin_cambios', 'interpretacion' => 'descenso_unilateral', 'oido_derecho' => 'normal_zona_lenguaje_con_descensos']);
        expect($cuarta->fresh()->sugerencias->pluck('sugerido', 'regla')['comparacion_base'])->toBe('sin_cambios')
            ->and($cuarta->fresh()->calculos['confirma'])->toBeNull();
    });

    it('si la profesional no la elige como base, no hay base', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($examen, celdas([10, 10, 10, 10, 10, 10, 10, 10]), ['nueva_base' => 'no']);

        expect(AudiometriaBase::count())->toBe(0)
            ->and(SugerenciaClinica::where('regla', 'nueva_base')->sole()->cambio())->toBeTrue();
    });

    it('la base impide dos vigentes por paciente y un umbral sin dato', function () {
        $primera = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($primera, celdas([10, 10, 10, 10, 10, 10, 10, 10]));
        $segunda = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);

        expect(fn () => DB::table('audiometria_base')->insert([
            'paciente_id' => $this->paciente->id, 'examen_id' => $segunda->id, 'vigente' => true, 'vigente_desde' => now(),
        ]))->toThrow(QueryException::class);

        expect(fn () => DB::table('audiometria_umbrales')->insert([
            'examen_id' => $segunda->id, 'oido' => 'derecho', 'via' => 'aerea', 'frecuencia' => 250, 'db' => null, 'no_respuesta' => false,
        ]))->toThrow(QueryException::class);
    });
});

describe('pantalla', function () {
    it('pinta los umbrales, el audiograma y los resultados, y recalcula al salir de cada celda', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        $pantalla = Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->set('seccion', 'umbrales')
            ->assertSee('Frecuencia (Hz)')
            ->assertSee('Cálculos con cortes de prueba')
            ->assertSee('El trabajador no tiene audiometría base.')
            ->assertDontSee('data-oido="derecho"', false);

        $pantalla->set('umbrales.derecho.500.db', '20')
            ->set('umbrales.derecho.1000.db', '30')
            ->set('umbrales.derecho.2000.db', '40')
            ->set('umbrales.derecho.3000.db', '50')
            ->assertSee('data-oido="derecho"', false)
            ->assertSee('35') // PTA del oído derecho
            ->set('umbrales.derecho.4000.db', '33')
            ->assertSee('aria-invalid="true"', false);

        expect(UmbralAudiometria::count())->toBe(0); // Recalcular no guarda: guarda el guardado automático.
    });

    it('al corregir un umbral se quita su error y quedan los demás', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->set('seccion', 'umbrales')
            ->set('umbrales.derecho.8000.db', '17')
            ->set('umbrales.izquierdo.500.db', '18')
            ->call('guardar')
            ->assertHasErrors(['umbrales.derecho.8000', 'umbrales.izquierdo.500'])
            ->set('umbrales.derecho.8000.db', '20')
            ->assertHasNoErrors('umbrales.derecho.8000')
            ->assertHasErrors('umbrales.izquierdo.500');
    });

    it('con base, muestra el cambio de cada frecuencia y dice "sin respuesta" donde no la hubo', function () {
        cerrarAudiometria(historiaAudiometria($this->paciente, $this->profesional, $this->plantilla), celdas([10, 10, 10, 10, 10, 10, 10, 10]));
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->set('seccion', 'umbrales')
            ->set('umbrales', celdas([10, 15, 20, 25, 30, 35, 'NR', 20], [10, 10, 10, 10, 10, 10, 10, 10]))
            ->assertSeeInOrder(['Base', 'Cambio', '0', '+5', '+10', '+15', '+20', '+25', 'NR', '+10'])
            ->assertSee('Oído derecho, 6000 Hz: sin respuesta (la base tenía 10 dB)')
            ->assertSee('Oído derecho, 4000 Hz: +25 dB');
    });

    it('avisa la calibración vencida y deja seguir', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->set('seccion', 'examen')
            ->assertSee('Audiómetro 1 · serie A-1')
            ->set('equipoId', (string) $this->vencido->id)
            ->assertSee('Calibración vencida el 30/09/2026.')
            ->assertSee('Puede continuar, pero el aviso quedará en la historia.')
            ->call('guardar')
            ->assertReturned(true);

        expect($examen->fresh()->equipo_id)->toBe($this->vencido->id);
    });

    it('acepta las sugerencias de un bloque y avisa si se elige otra', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        $pantalla = Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->set('umbrales', celdas([10, 10, 10, 10, 10, 10, 10, 10], [10, 10, 10, 10, 10, 40, 10, 10]))
            ->set('seccion', 'clasificacion')
            ->assertSee('Sugerido')
            ->call('aceptarSugerencias', 'clasificacion', 0)
            ->assertReturned(true)
            ->assertSet('respuestas.oido_derecho', 'normal')
            ->assertSet('respuestas.oido_izquierdo', 'normal_zona_lenguaje_con_descensos')
            ->assertSet('respuestas.interpretacion', 'descenso_unilateral')
            ->assertSet('respuestas.comparacion', 'no_se_compara')
            ->assertDontSee('Eligió una opción distinta de la sugerida');

        expect($examen->fresh()->respuestas['interpretacion'])->toBe('descenso_unilateral');

        $pantalla->set('respuestas.interpretacion', 'descenso_bilateral')
            ->assertSee('Eligió una opción distinta de la sugerida');
    });

    it('lista lo que falta del audiómetro y los umbrales, y cierra desde la pantalla', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        $this->actingAs($this->doctora);

        $pantalla = Livewire::test(FormularioExamen::class, ['examen' => $examen])
            ->set('seccion', FormularioExamen::REVISAR)
            ->assertSee('Falta elegir el audiómetro.')
            ->assertSee('Falta el umbral: Oído derecho, 250 Hz.');

        $pantalla->set('equipoId', (string) $this->vigente->id)
            ->set('umbrales', celdas([10, 10, 10, 10, 10, 10, 10, 10]))
            ->set('respuestas', respuestasAudiometria())
            ->call('cerrar')
            ->assertReturned(true)
            ->assertRedirect(route('hc.ver', $examen));

        expect($examen->fresh()->estado)->toBe(EstadoExamen::Cerrado);
    });

    it('la historia cerrada muestra los resultados como quedaron y lo que sugirió el sistema', function () {
        $examen = historiaAudiometria($this->paciente, $this->profesional, $this->plantilla);
        cerrarAudiometria($examen, celdas([10, 10, 10, 10, 10, 10, 10, 10]), ['nueva_base' => 'no']);

        // Aunque cambien los cortes, la historia cerrada muestra lo que se calculó al cerrar.
        config(['clinico.audiometria.frecuencias_pta' => [500]]);

        $this->actingAs($this->doctora);
        Livewire::test(VerHistoria::class, ['examen' => $examen])
            ->assertSee('Audiómetro 1 · serie A-1')
            ->assertSee('PTA (dB)')
            ->assertSee('El sistema sugirió: Si')
            ->assertSee('data-oido="izquierdo"', false);

        expect($examen->fresh()->calculos['oidos']['derecho']['pta'])->toBe(10);
    });
});
