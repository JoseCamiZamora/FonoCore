<?php

namespace App\Models;

use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\TipoExamen;
use App\Support\Auditoria\DatoReservado;
use App\Support\Documentos\FirmaHistoria;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Examen de una orden (HC-F1-05; plan §3.6 y §4). Nace en estado Asignado y sin cita; la cita
 * se la ponen las Acciones de App\Actions\Agenda (HC-F2-01). Su historia clínica (plantilla, respuestas, cierre y
 * notas) la manejan las de App\Actions\Examenes (HC-F3-01); sus PDF, App\Actions\Documentos (HC-F5-01).
 *
 * Protecciones del modelo (CLAUDE.md, regla 1, y §5):
 * - Un examen Cerrado nunca se modifica: las correcciones van como notas aclaratorias.
 * - El estado solo cambia por las transiciones de EstadoExamen::puedeTransicionarA().
 * - La versión de la plantilla no cambia después de abrir la historia (regla 2), y un examen no se borra.
 * Las otras dos capas de la regla 1 son la Policy y las Acciones.
 *
 * @phpstan-import-type Firma from FirmaHistoria
 *
 * @property int $id
 * @property int $orden_id
 * @property int $tipo_examen_id
 * @property int $enfasis_id
 * @property EstadoExamen $estado
 * @property int|null $profesional_id
 * @property int|null $cita_id
 * @property string|null $motivo_aplazamiento Si se sacó de su cita para hacerlo otro día (SacarExamenDeCita)
 * @property string|null $motivo_cancelacion Si se canceló sin cita (CancelarExamenes) o ya abierto (CancelarHistoria)
 * @property int|null $plantilla_id
 * @property array<string, mixed>|null $respuestas
 * @property int $revision
 * @property int|null $traido_de_id Historia cerrada de la que se trajeron antecedentes (HC-F5-08)
 * @property list<string>|null $por_confirmar Campos traídos que la profesional todavía no confirma
 * @property list<array{titulo: string, datos: list<array{etiqueta: string, valor: string}>}>|null $encabezado
 * @property CarbonImmutable|null $iniciado_en
 * @property CarbonImmutable|null $guardado_en
 * @property CarbonImmutable|null $cerrado_en
 * @property int|null $equipo_id Audiómetro con que se hizo (HC-F3-03)
 * @property array<string, mixed>|null $calculos PTA, SAL, ELI y Larsen (HC-F3-03) o VHI-10 (HC-F4-01), como se calcularon al cerrar
 * @property Firma|null $firma Quién la firmó, como estaba al cerrar (HC-F5-01)
 * @property-read Orden $orden
 * @property-read TipoExamen $tipoExamen
 * @property-read Enfasis $enfasis
 * @property-read Profesional|null $profesional
 * @property-read Cita|null $cita
 * @property-read PlantillaExamen|null $plantilla
 * @property-read Collection<int, NotaAclaratoria> $notas
 * @property-read Equipo|null $equipo
 * @property-read Collection<int, UmbralAudiometria> $umbrales
 * @property-read Collection<int, SugerenciaClinica> $sugerencias
 * @property-read Collection<int, Diagnostico> $diagnosticos
 * @property-read Collection<int, RecomendacionExamen> $recomendaciones
 * @property-read Collection<int, RespuestaVhi10> $respuestasVhi10
 * @property-read Collection<int, RemisionExamen> $remisiones
 * @property-read Collection<int, DocumentoExamen> $documentos
 */
class Examen extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'examenes';

    protected $fillable = ['tipo_examen_id', 'enfasis_id'];

    protected $attributes = [
        'estado' => 'asignado',
        'revision' => 0,
    ];

    /**
     * Contenido clínico o que puede decir algo de la salud del trabajador; el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'motivo_cancelacion' => DatoReservado::class,
        'motivo_aplazamiento' => DatoReservado::class,
        'respuestas' => DatoReservado::class,
        'por_confirmar' => DatoReservado::class,
        'encabezado' => DatoReservado::class,
        'calculos' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoExamen::class,
            'respuestas' => 'array',
            'por_confirmar' => 'array',
            'revision' => 'integer',
            'encabezado' => 'array',
            'calculos' => 'array',
            'firma' => 'array',
            'iniciado_en' => 'immutable_datetime',
            'guardado_en' => 'immutable_datetime',
            'cerrado_en' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Examen $examen) {
            $anterior = EstadoExamen::from((string) $examen->getRawOriginal('estado'));

            if ($anterior === EstadoExamen::Cerrado) {
                throw new LogicException('Un examen cerrado no se modifica: la corrección va como nota aclaratoria.');
            }

            if ($examen->isDirty('estado') && ! $anterior->puedeTransicionarA($examen->estado)) {
                throw new LogicException("Un examen {$anterior->etiqueta()} no puede pasar a {$examen->estado->etiqueta()}.");
            }

            if ($examen->isDirty('plantilla_id') && $examen->getRawOriginal('plantilla_id') !== null) {
                throw new LogicException('La versión de la plantilla no cambia después de abrir la historia.');
            }
        });

        static::deleting(fn () => throw new LogicException('Los exámenes no se borran: se cancelan.'));
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    /** @return BelongsTo<TipoExamen, $this> */
    public function tipoExamen(): BelongsTo
    {
        return $this->belongsTo(TipoExamen::class);
    }

    /** @return BelongsTo<Enfasis, $this> */
    public function enfasis(): BelongsTo
    {
        return $this->belongsTo(Enfasis::class);
    }

    /** @return BelongsTo<Profesional, $this> */
    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    /** @return BelongsTo<Cita, $this> */
    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class);
    }

    /** @return BelongsTo<PlantillaExamen, $this> */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(PlantillaExamen::class);
    }

    /** @return HasMany<NotaAclaratoria, $this> */
    public function notas(): HasMany
    {
        return $this->hasMany(NotaAclaratoria::class)->oldest()->oldest('id');
    }

    /** @return BelongsTo<Equipo, $this> */
    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    /** @return HasMany<UmbralAudiometria, $this> */
    public function umbrales(): HasMany
    {
        return $this->hasMany(UmbralAudiometria::class);
    }

    /** @return HasMany<SugerenciaClinica, $this> */
    public function sugerencias(): HasMany
    {
        return $this->hasMany(SugerenciaClinica::class)->orderBy('id');
    }

    /** @return HasMany<Diagnostico, $this> */
    public function diagnosticos(): HasMany
    {
        return $this->hasMany(Diagnostico::class)->orderBy('posicion');
    }

    /** @return HasMany<RecomendacionExamen, $this> */
    public function recomendaciones(): HasMany
    {
        return $this->hasMany(RecomendacionExamen::class)->orderBy('id');
    }

    /** @return HasMany<RespuestaVhi10, $this> */
    public function respuestasVhi10(): HasMany
    {
        return $this->hasMany(RespuestaVhi10::class)->orderBy('item');
    }

    /** @return HasMany<RemisionExamen, $this> */
    public function remisiones(): HasMany
    {
        return $this->hasMany(RemisionExamen::class)->orderBy('remision_id');
    }

    /** @return HasMany<DocumentoExamen, $this> */
    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoExamen::class)->orderByDesc('version');
    }

    /**
     * Sigue Asignado en una cita cuya atención ya empezó con otro examen (o que ya se cerró o se canceló): la cita
     * no se puede cambiar completa, así que este se pasa a otra fecha o se cancela solo (SacarExamenDeCita).
     */
    public function quedoPendienteEnSuCita(): bool
    {
        return $this->estado === EstadoExamen::Asignado
            && $this->cita?->estado === EstadoCita::Programada
            && $this->cita->examenes->contains(fn (Examen $otro) => $otro->estado !== EstadoExamen::Asignado);
    }

    /**
     * Los que esperan una cita: la misma regla de sePuedeAgendar(), en la consulta.
     *
     * @param  Builder<self>  $query
     */
    public function scopePorAgendar(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $sinCita) => $sinCita->whereIn('estado', [EstadoExamen::Asignado, EstadoExamen::Aplazado])->whereNull('cita_id'))
            ->orWhere('estado', EstadoExamen::NoSePresento));
    }

    /** Asignado sin cita, Aplazado en espera de fecha nueva o No se presentó (plan §3.6). */
    public function sePuedeAgendar(): bool
    {
        return match ($this->estado) {
            EstadoExamen::Asignado, EstadoExamen::Aplazado => $this->cita_id === null,
            EstadoExamen::NoSePresento => true,
            default => false,
        };
    }
}
