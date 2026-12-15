<?php

use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Agenda\CancelarCita;
use App\Actions\Agenda\ReprogramarCita;
use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Orden;
use App\Models\Profesional;
use App\Models\User;
use App\Support\Agenda\Bloque;
use App\Support\Agenda\BloquesLibres;
use App\Support\Auditoria\DatoReservado;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00'); // lunes
    $this->profesional = Profesional::factory()->create();
    Disponibilidad::factory()->for($this->profesional)->el('2026-12-15')->create();
    $this->orden = ordenConTamizYVoz();
});

function ordenConTamizYVoz(): Orden
{
    $orden = Orden::factory()->conTamiz()->create();
    $orden->examenes()->create(['tipo_examen_id' => OrdenFactory::tipoExamen('voz')->id, 'enfasis_id' => OrdenFactory::enfasis('sistema_fonatorio')->id]);

    return $orden;
}

function alas(string $hora, string $fecha = '2026-12-15'): CarbonImmutable
{
    return CarbonImmutable::parse("{$fecha} {$hora}");
}

/** @param  list<int>|null  $examenes */
function agendar(Orden $orden, string $hora, Profesional $profesional, ?array $examenes = null): Cita
{
    return app(AgendarExamenes::class)($orden, $examenes ?? $orden->examenes()->pluck('id')->all(), $profesional, alas($hora));
}

/** @return list<string> */
function camposConError(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

/** @return list<string> */
function horasLibres(Profesional $profesional): array
{
    return BloquesLibres::de($profesional, alas('00:00'), alas('23:59'))->map(fn (Bloque $b) => $b->inicio->format('H:i'))->all();
}

describe('agendar', function () {
    it('pone Tamiz y Voz de una orden en un solo bloque', function () {
        $cita = agendar($this->orden, '09:20', $this->profesional);

        expect($cita->fresh()->inicio->format('Y-m-d H:i'))->toBe('2026-12-15 09:20')
            ->and($cita->fresh()->fin->format('H:i'))->toBe('10:00')
            ->and($this->orden->examenes()->pluck('cita_id')->all())->toBe([$cita->id, $cita->id])
            ->and($this->orden->examenes()->pluck('profesional_id')->unique()->all())->toBe([$this->profesional->id])
            ->and(horasLibres($this->profesional))->toBe(['08:00', '08:40', '10:00', '10:40', '11:20'])
            ->and($cita->audits()->where('event', 'created')->exists())->toBeTrue();
    });

    it('agenda solo un examen y deja el otro sin cita para después', function () {
        [$tamiz, $voz] = $this->orden->examenes()->orderBy('id')->pluck('id')->all();

        agendar($this->orden, '08:00', $this->profesional, [$tamiz]);
        agendar($this->orden, '08:40', $this->profesional, [$voz]);

        expect(Cita::count())->toBe(2);
    });

    it('no agenda fuera de la disponibilidad ni a una hora que no empieza un bloque', function (string $hora) {
        expect(camposConError(fn () => agendar($this->orden, $hora, $this->profesional)))->toBe(['inicio'])
            ->and(Cita::count())->toBe(0);
    })->with(['antes' => '07:20', 'después' => '12:00', 'a mitad de bloque' => '08:20']);

    it('no agenda sobre un bloque ocupado', function () {
        agendar(ordenConTamizYVoz(), '09:20', $this->profesional);

        expect(camposConError(fn () => agendar($this->orden, '09:20', $this->profesional)))->toBe(['inicio'])
            ->and($this->orden->examenes()->whereNotNull('cita_id')->count())->toBe(0);
    });

    it('la base impide dos citas cruzadas aunque se salten la Acción (dos personas a la vez)', function () {
        agendar($this->orden, '09:20', $this->profesional);
        $otra = ordenConTamizYVoz();
        $insertar = fn (int $profesional) => DB::transaction(fn () => DB::table('citas')->insert([
            'orden_id' => $otra->id, 'profesional_id' => $profesional, 'inicio' => alas('09:40'), 'fin' => alas('10:20'), 'estado' => 'programada',
        ]));

        expect(fn () => $insertar($this->profesional->id))->toThrow(QueryException::class, 'citas_sin_cruces');

        $insertar(Profesional::factory()->create()->id);
        expect(Cita::count())->toBe(2);
    });

    it('no agenda horas que ya pasaron', function () {
        $this->travelTo('2026-12-15 09:00:00');

        expect(horasLibres($this->profesional))->toBe(['09:20', '10:00', '10:40', '11:20'])
            ->and(camposConError(fn () => agendar($this->orden, '08:40', $this->profesional)))->toBe(['inicio']);
    });

    it('no agenda sin exámenes, con los de otra orden ni los que ya tienen cita', function () {
        $ajeno = ordenConTamizYVoz()->examenes()->value('id');

        expect(camposConError(fn () => agendar($this->orden, '08:00', $this->profesional, [])))->toBe(['examenes'])
            ->and(camposConError(fn () => agendar($this->orden, '08:00', $this->profesional, [$ajeno])))->toBe(['examenes']);

        agendar($this->orden, '08:00', $this->profesional);

        expect(camposConError(fn () => agendar($this->orden, '08:40', $this->profesional)))->toBe(['examenes'])
            ->and(Cita::count())->toBe(1);
    });

    it('no agenda con una profesional inactiva o con su usuario inactivo', function (string $cual) {
        ($cual === 'profesional' ? $this->profesional : $this->profesional->usuario)->forceFill(['activo' => false])->save();

        expect(camposConError(fn () => agendar($this->orden, '08:00', $this->profesional)))->toBe(['profesional']);
    })->with(['profesional', 'usuario']);

    it('la base no deja un examen en la cita de otra orden', function () {
        $cita = agendar($this->orden, '08:00', $this->profesional);
        $ajeno = ordenConTamizYVoz()->examenes()->first();

        expect(fn () => DB::transaction(fn () => $ajeno->forceFill(['cita_id' => $cita->id])->save()))->toThrow(QueryException::class);
    });
});

describe('cambiar de hora', function () {
    it('mueve la cita con sus exámenes, libera la hora anterior y sigue Asignado', function () {
        $cita = agendar($this->orden, '09:20', $this->profesional);

        app(ReprogramarCita::class)($cita, $this->profesional, alas('11:20'));

        expect($cita->fresh()->inicio->format('H:i'))->toBe('11:20')
            ->and(horasLibres($this->profesional))->toContain('09:20')->not->toContain('11:20')
            ->and($this->orden->examenes()->get()->every(fn ($e) => $e->estado === EstadoExamen::Asignado && $e->cita_id === $cita->id))->toBeTrue()
            ->and($cita->audits()->where('event', 'updated')->exists())->toBeTrue();
    });

    it('la pasa a otra profesional, también en los exámenes', function () {
        $cita = agendar($this->orden, '09:20', $this->profesional);
        $otra = Profesional::factory()->create();
        Disponibilidad::factory()->for($otra)->el('2026-12-16')->create();

        app(ReprogramarCita::class)($cita, $otra, alas('08:00', '2026-12-16'));

        expect($cita->fresh()->profesional_id)->toBe($otra->id)
            ->and($this->orden->examenes()->pluck('profesional_id')->unique()->all())->toBe([$otra->id]);
    });

    it('no la mueve a una hora ocupada ni si ya se canceló o la atención empezó', function () {
        $cita = agendar($this->orden, '09:20', $this->profesional);
        agendar(ordenConTamizYVoz(), '10:00', $this->profesional);

        expect(camposConError(fn () => app(ReprogramarCita::class)($cita, $this->profesional, alas('10:00'))))->toBe(['inicio']);

        $this->orden->examenes()->first()->forceFill(['estado' => EstadoExamen::EnProceso])->save();

        expect(camposConError(fn () => app(ReprogramarCita::class)($cita, $this->profesional, alas('11:20'))))->toBe(['cita'])
            ->and(camposConError(fn () => app(CancelarCita::class)($cita, 'aplazado', 'No vino')))->toBe(['cita'])
            ->and($cita->fresh()->inicio->format('H:i'))->toBe('09:20');
    });
});

describe('cancelar', function () {
    it('aplaza los exámenes, que se pueden volver a agendar', function () {
        $cita = agendar($this->orden, '09:20', $this->profesional);

        app(CancelarCita::class)($cita, 'aplazado', ' Avisó que no puede venir ');

        expect($cita->fresh()->estado)->toBe(EstadoCita::Cancelada)
            ->and($cita->fresh()->motivo_cancelacion)->toBe('Avisó que no puede venir')
            ->and($this->orden->examenes()->get()->every(fn ($e) => $e->estado === EstadoExamen::Aplazado && $e->cita_id === null && $e->profesional_id === null))->toBeTrue();

        $nueva = agendar($this->orden, '09:20', $this->profesional);

        expect($this->orden->examenes()->get()->every(fn ($e) => $e->estado === EstadoExamen::Asignado && $e->cita_id === $nueva->id))->toBeTrue();
    });

    it('cancela los exámenes, que ya no se agendan', function () {
        $cita = agendar($this->orden, '09:20', $this->profesional);

        app(CancelarCita::class)($cita, 'cancelado', 'El trabajador se retiró');

        expect($this->orden->examenes()->get()->every(fn ($e) => $e->estado === EstadoExamen::Cancelado))->toBeTrue()
            ->and(horasLibres($this->profesional))->toContain('09:20')
            ->and(camposConError(fn () => agendar($this->orden, '09:20', $this->profesional)))->toBe(['examenes'])
            ->and(camposConError(fn () => app(CancelarCita::class)($cita, 'aplazado', 'Otra vez')))->toBe(['cita']);
    });

    it('exige el motivo y qué pasa con los exámenes', function (?string $destino, ?string $motivo, string $campo) {
        $cita = agendar($this->orden, '09:20', $this->profesional);

        expect(camposConError(fn () => app(CancelarCita::class)($cita, $destino, $motivo)))->toBe([$campo])
            ->and($cita->fresh()->estado)->toBe(EstadoCita::Programada);
    })->with([
        'sin motivo' => ['aplazado', '  ', 'motivo'],
        'sin destino' => [null, 'Motivo', 'destino'],
        'destino que no existe aquí' => ['cerrado', 'Motivo', 'destino'],
    ]);

    it('en la auditoría consta la cancelación, pero no el motivo', function () {
        $cita = agendar($this->orden, '09:20', $this->profesional);
        app(CancelarCita::class)($cita, 'aplazado', 'Está incapacitado');

        $registro = $cita->audits()->where('event', 'updated')->sole();

        expect($registro->new_values['estado'])->toBe('cancelada')
            ->and($registro->new_values['motivo_cancelacion'])->toBe(DatoReservado::TEXTO)
            ->and(json_encode($registro->getAttributes()))->not->toContain('incapacitado');
    });
});

it('agendan el Registrador y la Doctora; Super admin y Empresa no', function (Rol $rol, bool $puede) {
    $usuario = User::factory()->create()->assignRole($rol->value);
    $cita = agendar($this->orden, '08:00', $this->profesional);

    expect($usuario->can('viewAny', Cita::class))->toBe($puede)
        ->and($usuario->can('create', Cita::class))->toBe($puede)
        ->and($usuario->can('update', $cita))->toBe($puede)
        ->and($usuario->can('delete', $cita))->toBeFalse();
})->with([
    'registrador' => [Rol::Registrador, true],
    'doctora' => [Rol::Profesional, true],
    'super admin' => [Rol::SuperAdmin, false],
    'empresa' => [Rol::Empresa, false],
]);
