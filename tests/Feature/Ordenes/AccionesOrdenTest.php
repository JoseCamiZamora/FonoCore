<?php

use App\Actions\Ordenes\CrearOrden;
use App\Enums\EstadoExamen;
use App\Enums\Modalidad;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\Turno;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Seeders\CatalogosBaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(CatalogosBaseSeeder::class);
    CarbonImmutable::setTestNow('2026-12-11 10:00:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Datos válidos de una orden con Tamiz para un adulto, sin acompañante.
 *
 * @return array<string, mixed>
 */
function datosDeOrden(array $cambios = []): array
{
    return array_merge([
        'fecha' => '2026-12-11',
        'tipo_evaluacion_id' => OrdenFactory::tipoEvaluacion('periodico')->id,
        'examenes' => [OrdenFactory::tipoExamen('tamiz')->id],
        'cargo' => '  Operario de   montacargas ',
        'turno_id' => Turno::where('codigo', 'rotativo')->value('id'),
        'rango_salarial_id' => RangoSalarial::where('codigo', '1_a_2')->value('id'),
        'fuente_exposicion_id' => FuenteExposicion::where('codigo', 'empresa')->value('id'),
    ], $cambios);
}

function crearOrden(Paciente $paciente, array $cambios = []): Orden
{
    return app(CrearOrden::class)($paciente, datosDeOrden($cambios));
}

function erroresAlCrearOrden(Paciente $paciente, array $cambios = []): array
{
    try {
        crearOrden($paciente, $cambios);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

function acompanante(): array
{
    return [
        'acompanante_nombre' => 'Rosa Ríos',
        'acompanante_documento' => '52.123.456',
        'acompanante_parentesco' => 'Madre',
        'acompanante_telefono' => '310 555 1234',
    ];
}

describe('crear la orden', function () {
    it('crea la orden con su consecutivo y sus exámenes en Asignado, cada uno con su énfasis', function () {
        $paciente = Paciente::factory()->create();

        $orden = crearOrden($paciente, ['examenes' => [OrdenFactory::tipoExamen('tamiz')->id, OrdenFactory::tipoExamen('voz')->id]]);

        expect($orden->consecutivo)->toBeGreaterThan(0)
            ->and($orden->numero)->toBe(str_pad((string) $orden->consecutivo, 6, '0', STR_PAD_LEFT))
            ->and($orden->cargo)->toBe('Operario de montacargas')
            ->and($orden->modalidad)->toBe(Modalidad::Intramural)
            ->and($orden->examenes)->toHaveCount(2);

        $porCodigo = $orden->examenes->load('tipoExamen', 'enfasis')->mapWithKeys(fn (Examen $e) => [$e->tipoExamen->codigo => $e]);

        expect($porCodigo['tamiz']->estado)->toBe(EstadoExamen::Asignado)
            ->and($porCodigo['tamiz']->enfasis->codigo)->toBe('sistema_auditivo')
            ->and($porCodigo['voz']->estado)->toBe(EstadoExamen::Asignado)
            ->and($porCodigo['voz']->enfasis->codigo)->toBe('sistema_fonatorio')
            ->and($porCodigo['tamiz']->profesional_id)->toBeNull();
    });

    it('numera las órdenes en orden y sin repetir', function () {
        $paciente = Paciente::factory()->create();

        $primera = crearOrden($paciente);
        $segunda = crearOrden($paciente);

        expect($segunda->consecutivo)->toBe($primera->consecutivo + 1);
    });

    it('no repite el consecutivo con dos órdenes a la vez: la secuencia no espera a la otra transacción', function () {
        $paciente = Paciente::factory()->create();
        config(['database.connections.pgsql_paralela' => config('database.connections.pgsql')]);

        DB::beginTransaction();
        try {
            $orden = crearOrden($paciente);

            // Otra conexión (otra petición) pide su número mientras esta transacción sigue abierta.
            $otro = (int) DB::connection('pgsql_paralela')->scalar("SELECT nextval('ordenes_consecutivo_seq')");
        } finally {
            DB::rollBack();
            DB::connection('pgsql_paralela')->disconnect();
        }

        expect($otro)->not->toBe($orden->consecutivo)->toBeGreaterThan($orden->consecutivo);
    });

    it('la base rechaza un consecutivo repetido', function () {
        $orden = Orden::factory()->create();

        expect(fn () => Orden::factory()->create(['consecutivo' => $orden->consecutivo]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('si falla un examen no queda ni la orden ni ningún examen (transacción)', function () {
        $paciente = Paciente::factory()->create();
        $voz = OrdenFactory::tipoExamen('voz')->id;

        Event::listen('eloquent.creating: '.Examen::class, function (Examen $examen) use ($voz) {
            if ($examen->tipo_examen_id === $voz) {
                throw new RuntimeException('Falla simulada al crear el examen de voz.');
            }
        });

        expect(fn () => crearOrden($paciente, ['examenes' => [OrdenFactory::tipoExamen('tamiz')->id, $voz]]))
            ->toThrow(RuntimeException::class);

        expect(Orden::count())->toBe(0)->and(Examen::count())->toBe(0);
    });

    it('queda en la auditoría', function () {
        $orden = crearOrden(Paciente::factory()->create());

        expect($orden->audits()->where('event', 'created')->exists())->toBeTrue()
            ->and($orden->examenes->first()->audits()->where('event', 'created')->exists())->toBeTrue();
    });
});

describe('reglas', function () {
    it('no crea órdenes a un paciente con el registro incompleto', function () {
        $paciente = Paciente::factory()->create();
        $paciente->forceFill(['registro_completo' => false, 'foto_ruta' => null])->save();

        expect(erroresAlCrearOrden($paciente))->toHaveKey('paciente')
            ->and(Orden::count())->toBe(0);
    });

    it('exige al menos un examen y no acepta exámenes sin énfasis configurado', function () {
        $paciente = Paciente::factory()->create();
        $otro = OrdenFactory::tipoExamen('otoemisiones')->id;

        expect(erroresAlCrearOrden($paciente, ['examenes' => []]))->toHaveKey('examenes')
            ->and(erroresAlCrearOrden($paciente, ['examenes' => [$otro]]))->toHaveKey('examenes.0');
    });

    it('exige los obligatorios de la información laboral', function (string $campo) {
        expect(erroresAlCrearOrden(Paciente::factory()->create(), [$campo => null]))->toHaveKey($campo);
    })->with(['fecha', 'tipo_evaluacion_id', 'cargo', 'turno_id', 'rango_salarial_id', 'fuente_exposicion_id']);

    it('rechaza una fecha futura', function () {
        expect(erroresAlCrearOrden(Paciente::factory()->create(), ['fecha' => '2026-12-12']))->toHaveKey('fecha');
    });

    it('no acepta opciones de catálogo inactivas', function () {
        Turno::where('codigo', 'rotativo')->update(['activo' => false]);

        expect(erroresAlCrearOrden(Paciente::factory()->create()))->toHaveKey('turno_id');
    });
});

describe('empresas', function () {
    it('la orden de un paciente independiente no lleva empresas', function () {
        $paciente = Paciente::factory()->create();
        $empresa = Empresa::factory()->create();

        $orden = crearOrden($paciente, ['empresa_convenio_id' => $empresa->id, 'empresa_usuaria_id' => $empresa->id]);

        expect($orden->empresa_convenio_id)->toBeNull()->and($orden->empresa_usuaria_id)->toBeNull();
    });

    it('la de un empleado exige la convenio y copia la usuaria si no se cambia', function () {
        $empresa = Empresa::factory()->create();
        $paciente = Paciente::factory()->deEmpresa($empresa)->create();

        expect(erroresAlCrearOrden($paciente))->toHaveKey('empresa_convenio_id');

        $orden = crearOrden($paciente, ['empresa_convenio_id' => $empresa->id, 'empresa_usuaria_id' => Empresa::factory()->create()->id]);

        expect($orden->empresa_convenio_id)->toBe($empresa->id)
            ->and($orden->empresa_usuaria_id)->toBe($empresa->id);
    });

    it('guarda otra usuaria si se marca, y no puede ser la misma convenio', function () {
        $temporal = Empresa::factory()->create();
        $donde = Empresa::factory()->create();
        $paciente = Paciente::factory()->deEmpresa($donde)->create();

        $orden = crearOrden($paciente, ['empresa_convenio_id' => $temporal->id, 'otra_empresa_usuaria' => true, 'empresa_usuaria_id' => $donde->id]);

        expect($orden->empresa_convenio_id)->toBe($temporal->id)
            ->and($orden->empresa_usuaria_id)->toBe($donde->id)
            ->and(erroresAlCrearOrden($paciente, ['empresa_convenio_id' => $temporal->id, 'otra_empresa_usuaria' => true, 'empresa_usuaria_id' => $temporal->id]))
            ->toHaveKey('empresa_usuaria_id')
            ->and(erroresAlCrearOrden($paciente, ['empresa_convenio_id' => $temporal->id, 'otra_empresa_usuaria' => true]))
            ->toHaveKey('empresa_usuaria_id');
    });

    it('no acepta una empresa inactiva', function () {
        $empresa = Empresa::factory()->create(['activo' => false]);
        $paciente = Paciente::factory()->deEmpresa(Empresa::factory()->create())->create();

        expect(erroresAlCrearOrden($paciente, ['empresa_convenio_id' => $empresa->id]))->toHaveKey('empresa_convenio_id');
    });

    it('la base rechaza una orden con solo una de las dos empresas', function () {
        expect(fn () => Orden::factory()->create(['empresa_convenio_id' => Empresa::factory()->create()->id]))
            ->toThrow(QueryException::class, 'ordenes_empresas_check');
    });
});

describe('acompañante', function () {
    it('rechaza a un menor de edad sin acompañante', function () {
        $menor = Paciente::factory()->create(['fecha_nacimiento' => '2010-06-01']);

        expect(erroresAlCrearOrden($menor))->toHaveKeys(['acompanante_nombre', 'acompanante_documento', 'acompanante_parentesco', 'acompanante_telefono']);

        $orden = crearOrden($menor, acompanante());

        expect($orden->requiere_acompanante)->toBeTrue()
            ->and($orden->acompanante_documento)->toBe('52123456');
    });

    it('calcula la edad a la fecha de la orden: quien cumple 18 ese día ya no es menor', function () {
        $paciente = Paciente::factory()->create(['fecha_nacimiento' => '2008-12-11']);

        expect(erroresAlCrearOrden($paciente))->toBe([])
            ->and(erroresAlCrearOrden($paciente, ['fecha' => '2026-12-10']))->toHaveKey('acompanante_nombre');
    });

    it('acepta a un adulto sin la marca y sin acompañante, y descarta datos no pedidos', function () {
        $orden = crearOrden(Paciente::factory()->create(['fecha_nacimiento' => '1990-01-01']), acompanante());

        expect($orden->requiere_acompanante)->toBeFalse()
            ->and($orden->acompanante_nombre)->toBeNull();
    });

    it('exige el acompañante a un adulto si se marca que lo requiere', function () {
        $adulto = Paciente::factory()->create(['fecha_nacimiento' => '1940-01-01']);

        expect(erroresAlCrearOrden($adulto, ['requiere_acompanante' => true]))->toHaveKey('acompanante_nombre')
            ->and(crearOrden($adulto, ['requiere_acompanante' => true] + acompanante())->acompanante_nombre)->toBe('Rosa Ríos');
    });

    it('pide los datos del responsable solo si es otra persona', function () {
        $menor = Paciente::factory()->create(['fecha_nacimiento' => '2015-03-03']);

        expect(erroresAlCrearOrden($menor, acompanante() + ['responsable_es_otro' => true]))->toHaveKey('responsable_nombre');

        $orden = crearOrden($menor, acompanante() + [
            'responsable_es_otro' => true,
            'responsable_nombre' => 'Carlos Gómez',
            'responsable_documento' => '79111222',
            'responsable_parentesco' => 'Padre',
            'responsable_telefono' => '320 000 0000',
        ]);

        expect($orden->responsable_es_otro)->toBeTrue()->and($orden->responsable_nombre)->toBe('Carlos Gómez');
    });

    it('la base exige los datos del acompañante cuando se requiere', function () {
        expect(fn () => Orden::factory()->create(['requiere_acompanante' => true]))
            ->toThrow(QueryException::class, 'ordenes_acompanante_check');
    });
});

describe('examen', function () {
    it('no deja saltarse transiciones ni modificar un examen cerrado', function () {
        $examen = Orden::factory()->conTamiz()->create()->examenes()->sole();

        expect(fn () => $examen->forceFill(['estado' => EstadoExamen::Cerrado])->save())->toThrow(LogicException::class);

        $examen->refresh()->forceFill(['estado' => EstadoExamen::EnProceso])->save();
        $examen->forceFill([
            'estado' => EstadoExamen::Cerrado, 'plantilla_id' => PlantillaExamen::factory()->create()->id,
            'profesional_id' => Profesional::factory()->create()->id, 'respuestas' => [], 'encabezado' => [], 'cerrado_en' => now(),
        ])->save();

        expect(fn () => $examen->refresh()->forceFill(['profesional_id' => null, 'enfasis_id' => OrdenFactory::enfasis('sistema_fonatorio')->id])->save())
            ->toThrow(LogicException::class, 'cerrado');
    });

    it('la base rechaza un estado que no existe', function () {
        $examen = Orden::factory()->conTamiz()->create()->examenes()->sole();

        expect(fn () => DB::table('examenes')->where('id', $examen->id)->update(['estado' => 'borrado']))
            ->toThrow(QueryException::class, 'examenes_estado_check');
    });
});
