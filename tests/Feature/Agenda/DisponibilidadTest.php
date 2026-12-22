<?php

use App\Actions\Agenda\ActualizarDisponibilidad;
use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Agenda\PublicarDisponibilidad;
use App\Actions\Agenda\QuitarDisponibilidad;
use App\Enums\Rol;
use App\Models\Disponibilidad;
use App\Models\Orden;
use App\Models\Profesional;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    $this->travelTo('2026-12-14 07:00:00');
    $this->profesional = Profesional::factory()->create();
});

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeEspacio(array $cambios = []): array
{
    return $cambios + ['fecha' => '2026-12-15', 'desde' => '08:00', 'hasta' => '12:00', 'duracion' => 40, 'repite' => false, 'repetir_hasta' => null, 'dias' => [1, 2, 3, 4, 5, 6]];
}

/** @return array<string, list<string>> */
function erroresDeAgenda(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

describe('publicar', function () {
    it('publica un espacio y queda en la auditoría', function () {
        $espacio = app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio())->espacios->sole();

        expect($espacio->fresh()->inicio->format('Y-m-d H:i'))->toBe('2026-12-15 08:00')
            ->and($espacio->fresh()->fin->format('Y-m-d H:i'))->toBe('2026-12-15 12:00')
            ->and($espacio->duracion_minutos)->toBe(40)
            ->and($espacio->audits()->where('event', 'created')->exists())->toBeTrue();
    });

    it('repite todos los días de atención entre las dos fechas, incluidas, sin el domingo', function () {
        $espacios = app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio(['fecha' => '2026-12-17', 'repite' => true, 'repetir_hasta' => '2026-12-22']))->espacios;

        expect($espacios->map(fn (Disponibilidad $d) => $d->fresh()->inicio->format('Y-m-d H:i').' a '.$d->fresh()->fin->format('H:i'))->all())->toBe([
            '2026-12-17 08:00 a 12:00', '2026-12-18 08:00 a 12:00', '2026-12-19 08:00 a 12:00',
            '2026-12-21 08:00 a 12:00', '2026-12-22 08:00 a 12:00',
        ]);
    });

    it('publica solo los días marcados, aunque el primero no lo esté', function () {
        $espacios = app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio(['repite' => true, 'repetir_hasta' => '2026-12-24', 'dias' => ['3', '5']]))->espacios;

        expect($espacios->map(fn (Disponibilidad $d) => $d->inicio->format('Y-m-d'))->all())
            ->toBe(['2026-12-16', '2026-12-18', '2026-12-23']);
    });

    it('al repetir deja por fuera los festivos, salvo que se pida incluirlos', function (bool $incluir, array $fechas) {
        $espacios = app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio([
            'fecha' => '2026-12-24', 'repite' => true, 'repetir_hasta' => '2027-01-02', 'dias' => [4, 5, 6], 'incluir_festivos' => $incluir,
        ]))->espacios;

        expect($espacios->map(fn (Disponibilidad $d) => $d->inicio->format('m-d'))->all())->toBe($fechas);
    })->with([
        'sin festivos' => [false, ['12-24', '12-26', '12-31', '01-02']],
        'con festivos' => [true, ['12-24', '12-25', '12-26', '12-31', '01-01', '01-02']],
    ]);

    it('un solo espacio sí se puede publicar en festivo', function () {
        app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio(['fecha' => '2026-12-25']));

        expect(Disponibilidad::sole()->inicio->format('Y-m-d'))->toBe('2026-12-25');
    });

    it('con un solo día marcado repite cada semana', function () {
        $espacios = app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio(['repite' => true, 'repetir_hasta' => '2027-01-05', 'dias' => [2]]))->espacios;

        expect($espacios->map(fn (Disponibilidad $d) => $d->inicio->format('Y-m-d H:i'))->all())
            ->toBe(['2026-12-15 08:00', '2026-12-22 08:00', '2026-12-29 08:00', '2027-01-05 08:00']);
    });

    it('al repetir salta los días que se cruzan con otro espacio y dice cuáles', function () {
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-22', '11:00', '13:00')->create();

        Disponibilidad::factory()->for($this->profesional)->el('2026-12-23', '14:00', '16:00')->create(); // No se cruza.
        Disponibilidad::factory()->el('2026-12-21')->create(); // De otra profesional.

        $publicacion = app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio(['fecha' => '2026-12-21', 'repite' => true, 'repetir_hasta' => '2026-12-24']));

        expect($publicacion->espacios->map(fn (Disponibilidad $d) => $d->inicio->format('Y-m-d'))->all())->toBe(['2026-12-21', '2026-12-23', '2026-12-24'])
            ->and(array_map(fn (CarbonImmutable $f) => $f->format('Y-m-d'), $publicacion->saltados))->toBe(['2026-12-22']);
    });

    it('un solo espacio que se cruza no se publica', function () {
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-15', '11:00', '13:00')->create();

        expect(erroresDeAgenda(fn () => app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio()))['desde'][0])->toContain('15/12/2026')
            ->and(Disponibilidad::count())->toBe(1);
    });

    it('si todos los días se cruzan no publica ninguno; nombra los primeros y cuenta los demás', function () {
        $datos = datosDeEspacio(['repite' => true, 'repetir_hasta' => '2026-12-23']);
        app(PublicarDisponibilidad::class)($this->profesional, $datos);

        expect(erroresDeAgenda(fn () => app(PublicarDisponibilidad::class)($this->profesional, $datos))['desde'][0])
            ->toContain('21/12/2026 y 2 más.')->not->toContain('22/12/2026')
            ->and(Disponibilidad::count())->toBe(8);
    });

    it('rechaza datos que no sirven', function (array $cambios, string $campo) {
        expect(erroresDeAgenda(fn () => app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio($cambios))))->toHaveKey($campo)
            ->and(Disponibilidad::count())->toBe(0);
    })->with([
        'fecha pasada' => [['fecha' => '2026-12-12'], 'fecha'],
        'domingo' => [['fecha' => '2026-12-20'], 'fecha'],
        'sin fecha' => [['fecha' => ''], 'fecha'],
        'termina antes de empezar' => [['hasta' => '07:00'], 'hasta'],
        'no cabe ninguna cita' => [['hasta' => '08:30'], 'hasta'],
        'horario que ya pasó' => [['fecha' => '2026-12-14', 'desde' => '05:00', 'hasta' => '06:30'], 'hasta'],
        'duración muy corta' => [['duracion' => 5], 'duracion'],
        'repetir sin fecha final' => [['repite' => true], 'repetir_hasta'],
        'repetir demasiadas semanas' => [['repite' => true, 'repetir_hasta' => '2027-12-31'], 'repetir_hasta'],
        'repetir sin días' => [['repite' => true, 'repetir_hasta' => '2026-12-22', 'dias' => []], 'dias'],
        'repetir en domingo' => [['repite' => true, 'repetir_hasta' => '2026-12-22', 'dias' => [7]], 'dias.0'],
        'ningún día marcado cae en el rango' => [['repite' => true, 'repetir_hasta' => '2026-12-16', 'dias' => [5]], 'dias'],
        'solo quedan festivos' => [['repite' => true, 'repetir_hasta' => '2026-12-25', 'fecha' => '2026-12-21', 'dias' => [5]], 'dias'],
    ]);

    it('acepta el sábado', function () {
        app(PublicarDisponibilidad::class)($this->profesional, datosDeEspacio(['fecha' => '2026-12-19']));

        expect(Disponibilidad::sole()->inicio->format('Y-m-d'))->toBe('2026-12-19');
    });

    it('otra profesional puede publicar a la misma hora; la misma, no, ni por fuera de la Acción', function () {
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-15')->create();
        Disponibilidad::factory()->el('2026-12-15')->create();

        expect(fn () => DB::transaction(fn () => Disponibilidad::factory()->for($this->profesional)->el('2026-12-15', '11:00', '13:00')->create()))
            ->toThrow(QueryException::class, 'disponibilidades_sin_cruces');
    });
});

describe('editar y quitar', function () {
    beforeEach(function () {
        $this->espacio = Disponibilidad::factory()->for($this->profesional)->el('2026-12-15')->create();
        $this->agendar = fn (string $hora) => app(AgendarExamenes::class)(
            $orden = Orden::factory()->conTamiz()->create(), $orden->examenes()->pluck('id')->all(),
            $this->profesional, CarbonImmutable::parse("2026-12-15 {$hora}"),
        );
    });

    it('cambia las horas si las citas siguen cabiendo', function () {
        ($this->agendar)('09:20');

        app(ActualizarDisponibilidad::class)($this->espacio, datosDeEspacio(['desde' => '09:00', 'hasta' => '11:00']));

        expect($this->espacio->fresh()->inicio->format('H:i'))->toBe('09:00');
    });

    it('no deja una cita por fuera', function (array $cambios) {
        ($this->agendar)('09:20');

        $errores = erroresDeAgenda(fn () => app(ActualizarDisponibilidad::class)($this->espacio, datosDeEspacio($cambios)));

        expect($errores['desde'][0])->toContain('09:20')
            ->and($this->espacio->fresh()->inicio->format('Y-m-d H:i'))->toBe('2026-12-15 08:00');
    })->with([
        'empieza después' => [['desde' => '09:40']],
        'termina antes' => [['hasta' => '09:30']],
        'otro día' => [['fecha' => '2026-12-16']],
    ]);

    it('no lo mueve sobre otro espacio', function () {
        Disponibilidad::factory()->for($this->profesional)->el('2026-12-16')->create();

        expect(erroresDeAgenda(fn () => app(ActualizarDisponibilidad::class)($this->espacio, datosDeEspacio(['fecha' => '2026-12-16']))))->toHaveKey('desde');
    });

    it('quita un espacio sin citas y lo deja en la auditoría', function () {
        app(QuitarDisponibilidad::class)($this->espacio);

        expect(Disponibilidad::count())->toBe(0)
            ->and(DB::table('auditoria')->where('event', 'deleted')->where('auditable_type', Disponibilidad::class)->exists())->toBeTrue();
    });

    it('no quita un espacio con citas', function () {
        ($this->agendar)('08:00');

        expect(erroresDeAgenda(fn () => app(QuitarDisponibilidad::class)($this->espacio))['disponibilidad'][0])->toContain('1 cita')
            ->and(Disponibilidad::count())->toBe(1);
    });
});

describe('DisponibilidadPolicy', function () {
    it('solo la profesional publica', function (Rol $rol, bool $puede) {
        $usuario = User::factory()->create()->assignRole($rol->value);
        Profesional::factory()->for($usuario, 'usuario')->create();

        expect($usuario->can('viewAny', Disponibilidad::class))->toBe($puede)
            ->and($usuario->can('create', Disponibilidad::class))->toBe($puede);
    })->with([
        'profesional' => [Rol::Profesional, true],
        'registrador' => [Rol::Registrador, false],
        'super admin' => [Rol::SuperAdmin, false],
        'empresa' => [Rol::Empresa, false],
    ]);

    it('cada profesional solo edita y quita la suya', function () {
        $propia = Disponibilidad::factory()->create();
        $ajena = Disponibilidad::factory()->create();
        $doctora = $propia->profesional->usuario->assignRole(Rol::Profesional->value);

        foreach (['view', 'update', 'delete'] as $accion) {
            expect($doctora->can($accion, $propia))->toBeTrue()
                ->and($doctora->can($accion, $ajena))->toBeFalse();
        }
    });

    it('sin datos profesionales activos no publica', function () {
        $sinDatos = User::factory()->create()->assignRole(Rol::Profesional->value);
        $inactiva = User::factory()->create()->assignRole(Rol::Profesional->value);
        Profesional::factory()->for($inactiva, 'usuario')->create()->forceFill(['activo' => false])->save();

        expect($sinDatos->can('create', Disponibilidad::class))->toBeFalse()
            ->and($inactiva->fresh()->can('create', Disponibilidad::class))->toBeFalse();
    });
});
