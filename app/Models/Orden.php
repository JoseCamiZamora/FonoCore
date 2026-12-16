<?php

namespace App\Models;

use App\Enums\EstadoExamen;
use App\Enums\Modalidad;
use App\Enums\TipoTextoLegal;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\Turno;
use Carbon\CarbonImmutable;
use Database\Factories\OrdenFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Orden: cada atención del paciente (HC-F1-05, plan §4). Lleva el encabezado y la información laboral
 * que heredan sus exámenes (CLAUDE.md, regla 3). La crea la Acción CrearOrden, en una transacción con
 * sus exámenes. No se borra.
 *
 * El consecutivo no es asignable: lo toma CrearOrden de la secuencia ordenes_consecutivo_seq.
 *
 * @property int $id
 * @property int $consecutivo
 * @property int $paciente_id
 * @property CarbonImmutable $fecha
 * @property int $tipo_evaluacion_id
 * @property Modalidad $modalidad
 * @property int|null $empresa_convenio_id
 * @property int|null $empresa_usuaria_id
 * @property string $cargo
 * @property string|null $descripcion_cargo
 * @property string|null $area
 * @property int $turno_id
 * @property int $rango_salarial_id
 * @property int $fuente_exposicion_id
 * @property bool $requiere_acompanante
 * @property string|null $acompanante_nombre
 * @property string|null $acompanante_documento
 * @property string|null $acompanante_parentesco
 * @property string|null $acompanante_telefono
 * @property bool $responsable_es_otro
 * @property string|null $responsable_nombre
 * @property string|null $responsable_documento
 * @property string|null $responsable_parentesco
 * @property string|null $responsable_telefono
 * @property-read string $numero
 * @property-read Paciente $paciente
 * @property-read TipoEvaluacion $tipoEvaluacion
 * @property-read Empresa|null $empresaConvenio
 * @property-read Empresa|null $empresaUsuaria
 * @property-read Collection<int, Examen> $examenes
 * @property-read Collection<int, Cita> $citas
 * @property-read Collection<int, Consentimiento> $consentimientos
 */
class Orden extends Model implements Auditable
{
    use AuditableTrait;

    /** @use HasFactory<OrdenFactory> */
    use HasFactory;

    protected $table = 'ordenes';

    protected $fillable = [
        'paciente_id', 'fecha', 'tipo_evaluacion_id', 'modalidad',
        'empresa_convenio_id', 'empresa_usuaria_id',
        'cargo', 'descripcion_cargo', 'area', 'turno_id', 'rango_salarial_id', 'fuente_exposicion_id',
        'requiere_acompanante', 'acompanante_nombre', 'acompanante_documento', 'acompanante_parentesco', 'acompanante_telefono',
        'responsable_es_otro', 'responsable_nombre', 'responsable_documento', 'responsable_parentesco', 'responsable_telefono',
    ];

    protected $attributes = [
        'modalidad' => 'intramural',
        'requiere_acompanante' => false,
        'responsable_es_otro' => false,
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'immutable_date',
            'modalidad' => Modalidad::class,
            'requiere_acompanante' => 'boolean',
            'responsable_es_otro' => 'boolean',
        ];
    }

    /** Consecutivo con ceros a la izquierda (000124). */
    public function getNumeroAttribute(): string
    {
        return str_pad((string) $this->consecutivo, (int) config('ordenes.digitos_consecutivo'), '0', STR_PAD_LEFT);
    }

    /**
     * Por trabajador (nombre o documento) o por número de orden, con o sin ceros.
     *
     * @param  Builder<self>  $query
     */
    public function scopeBuscar(Builder $query, string $texto): void
    {
        $texto = trim($texto);

        if ($texto === '') {
            return;
        }

        $query->where(function (Builder $q) use ($texto) {
            $q->whereHas('paciente', fn ($p) => $p->buscar($texto));

            if (preg_match('/\A\d{1,18}\z/', $texto) === 1) {
                $q->orWhere('consecutivo', (int) $texto);
            }
        });
    }

    /**
     * Las que todavía tienen algún examen por atender o por cerrar.
     *
     * @param  Builder<self>  $query
     */
    public function scopeConExamenesAbiertos(Builder $query): void
    {
        $abiertos = array_filter(EstadoExamen::cases(), fn (EstadoExamen $estado) => ! $estado->esFinal());

        $query->whereHas('examenes', fn ($q) => $q->whereIn('estado', $abiertos));
    }

    /** @return BelongsTo<Paciente, $this> */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    /** @return BelongsTo<TipoEvaluacion, $this> */
    public function tipoEvaluacion(): BelongsTo
    {
        return $this->belongsTo(TipoEvaluacion::class);
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresaConvenio(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_convenio_id');
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresaUsuaria(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_usuaria_id');
    }

    /** @return BelongsTo<Turno, $this> */
    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class);
    }

    /** @return BelongsTo<RangoSalarial, $this> */
    public function rangoSalarial(): BelongsTo
    {
        return $this->belongsTo(RangoSalarial::class);
    }

    /** @return BelongsTo<FuenteExposicion, $this> */
    public function fuenteExposicion(): BelongsTo
    {
        return $this->belongsTo(FuenteExposicion::class);
    }

    /** @return HasMany<Examen, $this> */
    public function examenes(): HasMany
    {
        return $this->hasMany(Examen::class);
    }

    /** @return HasMany<Cita, $this> */
    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class);
    }

    /** @return HasMany<Consentimiento, $this> */
    public function consentimientos(): HasMany
    {
        return $this->hasMany(Consentimiento::class);
    }

    /**
     * La orden tiene firmados todos los documentos (consentimiento del examen y autorización de datos), en ella o
     * heredados de la firma del paciente.
     * Sin ellos no se atiende al paciente (HC-F1-06).
     */
    public function tieneConsentimiento(): bool
    {
        $consentimientos = $this->relationLoaded('consentimientos') ? $this->consentimientos : $this->consentimientos()->get();
        $firmados = $consentimientos->map(fn (Consentimiento $c) => $c->tipo->value)->all();

        return array_diff(array_column(TipoTextoLegal::cases(), 'value'), $firmados) === [];
    }
}
