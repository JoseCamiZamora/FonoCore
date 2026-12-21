<?php

namespace App\Support\Auditoria;

use App\Models\AudiometriaBase;
use App\Models\Cita;
use App\Models\Consentimiento;
use App\Models\Diagnostico;
use App\Models\DocumentoExamen;
use App\Models\Examen;
use App\Models\NotaAclaratoria;
use App\Models\Orden;
use App\Models\RecomendacionExamen;
use App\Models\RemisionExamen;
use App\Models\RespuestaVhi10;
use App\Models\SugerenciaClinica;
use App\Models\UmbralAudiometria;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Filtros de la auditoría (HC-F5-06). La pantalla y el Excel usan este mismo objeto, así el archivo trae lo que se ve.
 *
 * Junta en una sola lista los cambios de la tabla "auditoria" y las descargas de certificados del portal
 * (descargas_certificado), que se guardan aparte (decisión del 17 de diciembre de 2026). Cada fila: fuente, id, fecha,
 * usuario_id, evento, tipo y registro.
 */
final readonly class FiltroAuditoria
{
    public const ACCIONES = ['creo' => 'Creó', 'cambio' => 'Cambió', 'borro' => 'Borró', 'roles' => 'Cambió roles', 'descargo' => 'Descargó'];

    /** Lo que depende de una historia y guarda su examen_id. */
    private const DE_EXAMEN = [
        Diagnostico::class, UmbralAudiometria::class, RecomendacionExamen::class, RemisionExamen::class, RespuestaVhi10::class,
        SugerenciaClinica::class, NotaAclaratoria::class, DocumentoExamen::class, AudiometriaBase::class,
    ];

    private function __construct(
        private ?CarbonImmutable $desde,
        private ?CarbonImmutable $hasta,
        private ?int $usuario,
        private string $accion,
        private string $grupo,
        private ?int $orden,
    ) {}

    /** @return array<string, list<string>> */
    public static function reglas(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'usuario' => ['nullable', 'regex:/\A\d{1,18}\z/'],
            'accion' => ['nullable', 'in:'.implode(',', array_keys(self::ACCIONES))],
            'grupo' => ['nullable', 'in:'.implode(',', array_keys(PresentacionAuditoria::GRUPOS))],
            'orden' => ['nullable', 'regex:/\A\d{1,9}\z/'],
        ];
    }

    /** @param  array<string, mixed>  $datos  Ya validados con reglas() */
    public static function desde(array $datos): self
    {
        $texto = fn (string $clave) => is_scalar($datos[$clave] ?? null) ? trim((string) $datos[$clave]) : '';
        $fecha = fn (string $clave) => $texto($clave) === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', $texto($clave), config('app.timezone'));
        $numero = fn (string $clave) => $texto($clave) === '' ? null : (int) $texto($clave);

        return new self($fecha('desde'), $fecha('hasta'), $numero('usuario'), $texto('accion'), $texto('grupo'), $numero('orden'));
    }

    /** Las filas, la más reciente primero. */
    public function consulta(): Builder
    {
        $tabla = (string) config('audit.drivers.database.table', 'auditoria');
        $partes = [];

        if ($this->accion !== 'descargo') {
            $cambios = DB::table($tabla)
                ->select('id', DB::raw("'cambio' as fuente"), 'created_at as fecha', 'user_id as usuario_id', 'event as evento', 'auditable_type as tipo', 'auditable_id as registro')
                // Un cambio sin campos (por ejemplo, el token de «Recordarme», que no se audita) no dice nada.
                ->whereRaw("NOT (event = 'updated' AND COALESCE(old_values::text, '[]') IN ('[]', '{}') AND COALESCE(new_values::text, '[]') IN ('[]', '{}'))");
            $cambios = DB::query()->fromSub($cambios, 'c')
                ->when($this->accion === 'creo', fn ($q) => $q->where('evento', 'created'))
                ->when($this->accion === 'cambio', fn ($q) => $q->whereIn('evento', ['updated', 'restored', User::EVENTO_CONTRASENA]))
                ->when($this->accion === 'borro', fn ($q) => $q->where('evento', 'deleted'))
                ->when($this->accion === 'roles', fn ($q) => $q->where('evento', 'like', 'rol\_%'))
                ->when($this->grupo !== '', fn ($q) => $q->where(fn ($q) => $q->whereIn('tipo', PresentacionAuditoria::clasesDe($this->grupo))
                    ->when($this->grupo === 'configuracion', fn ($q) => $q->orWhere('tipo', 'like', 'App\\\\Models\\\\Catalogos\\\\%'))))
                ->when($this->orden !== null, fn ($q) => $this->deLaOrden($q));
            $partes[] = $this->fechas($cambios);
        }

        if (in_array($this->accion, ['', 'descargo'], true) && in_array($this->grupo, ['', 'documentos'], true)) {
            $descargas = DB::table('descargas_certificado')
                ->select('id', DB::raw("'descarga' as fuente"), 'descargado_en as fecha', 'usuario_id', DB::raw("'descargo' as evento"), DB::raw('? as tipo'), 'documento_id as registro')
                ->addBinding(DocumentoExamen::class, 'select');
            $descargas = DB::query()->fromSub($descargas, 'd')
                ->when($this->orden !== null, fn ($q) => $q->whereIn('registro', $this->documentosDeLaOrden()));
            $partes[] = $this->fechas($descargas);
        }

        // Ninguna parte aplica (por ejemplo, descargas de una historia): una consulta vacía con las mismas columnas.
        $union = array_shift($partes) ?? DB::table($tabla)->selectRaw("id, 'cambio' as fuente, created_at as fecha, user_id as usuario_id, event as evento, auditable_type as tipo, auditable_id as registro")->whereRaw('false');
        foreach ($partes as $parte) {
            $union->unionAll($parte);
        }

        return DB::query()->fromSub($union, 'auditoria_unida')
            ->when($this->usuario !== null, fn ($q) => $q->where('usuario_id', $this->usuario))
            ->orderByDesc('fecha')
            ->orderByDesc('id');
    }

    private function fechas(Builder $consulta): Builder
    {
        return $consulta
            ->when($this->desde, fn ($q, CarbonImmutable $dia) => $q->where('fecha', '>=', $dia))
            ->when($this->hasta, fn ($q, CarbonImmutable $dia) => $q->where('fecha', '<', $dia->addDay()));
    }

    /** Los cambios de una orden: ella, sus citas, firmas, historias y lo que cuelga de cada historia. */
    private function deLaOrden(Builder $consulta): void
    {
        $ordenId = DB::table('ordenes')->where('consecutivo', $this->orden)->value('id') ?? 0;
        $examenes = DB::table('examenes')->where('orden_id', $ordenId)->select('id');

        $consulta->where(function (Builder $q) use ($ordenId, $examenes) {
            $q->where(fn ($q) => $q->where('tipo', Orden::class)->where('registro', $ordenId))
                ->orWhere(fn ($q) => $q->where('tipo', Cita::class)->whereIn('registro', DB::table('citas')->where('orden_id', $ordenId)->select('id')))
                ->orWhere(fn ($q) => $q->where('tipo', Consentimiento::class)->whereIn('registro', DB::table('consentimientos')->where('orden_id', $ordenId)->select('id')))
                ->orWhere(fn ($q) => $q->where('tipo', Examen::class)->whereIn('registro', $examenes));

            foreach (self::DE_EXAMEN as $clase) {
                $q->orWhere(fn ($q) => $q->where('tipo', $clase)->whereIn('registro', DB::table((new $clase)->getTable())->whereIn('examen_id', $examenes)->select('id')));
            }
        });
    }

    private function documentosDeLaOrden(): Builder
    {
        return DB::table('documentos_examen')->join('examenes', 'examenes.id', '=', 'documentos_examen.examen_id')
            ->join('ordenes', 'ordenes.id', '=', 'examenes.orden_id')->where('ordenes.consecutivo', $this->orden)->select('documentos_examen.id');
    }
}
