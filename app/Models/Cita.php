<?php

namespace App\Models;

use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Support\Auditoria\DatoReservado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Cita de una orden con una profesional (HC-F2-01). Atiende uno o varios de sus exámenes (Tamiz y Voz caben en
 * la misma). La crean y cambian las Acciones AgendarExamenes, ReprogramarCita y CancelarCita; no se borra.
 *
 * @property int $id
 * @property int $orden_id
 * @property int $profesional_id
 * @property CarbonImmutable $inicio
 * @property CarbonImmutable $fin
 * @property EstadoCita $estado
 * @property string|null $motivo_cancelacion
 * @property-read Orden $orden
 * @property-read Profesional $profesional
 * @property-read Collection<int, Examen> $examenes
 */
class Cita extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'citas';

    protected $fillable = ['inicio', 'fin'];

    protected $attributes = ['estado' => 'programada'];

    /**
     * El motivo es texto libre y puede decir algo de la salud del trabajador; el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'motivo_cancelacion' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return [
            'inicio' => 'immutable_datetime',
            'fin' => 'immutable_datetime',
            'estado' => EstadoCita::class,
        ];
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    /** @return BelongsTo<Profesional, $this> */
    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    /** @return HasMany<Examen, $this> */
    public function examenes(): HasMany
    {
        return $this->hasMany(Examen::class)->orderBy('id');
    }

    /** @param  Builder<self>  $query */
    public function scopeProgramadas(Builder $query): void
    {
        $query->where('estado', EstadoCita::Programada);
    }

    /**
     * Las que se cruzan con un rango de horas (tocarse en el borde no es cruzarse).
     *
     * @param  Builder<self>  $query
     */
    public function scopeEntre(Builder $query, CarbonImmutable $desde, CarbonImmutable $hasta): void
    {
        $query->where('inicio', '<', $hasta)->where('fin', '>', $desde);
    }

    /**
     * Se puede cambiar de hora o cancelar mientras esté programada y la atención no haya empezado.
     */
    public function sePuedeCambiar(): bool
    {
        return $this->estado === EstadoCita::Programada
            && $this->examenes->isNotEmpty()
            && $this->examenes->every(fn (Examen $examen) => $examen->estado === EstadoExamen::Asignado);
    }

    /** El trabajador no llegó: solo desde la hora de la cita. */
    public function sePuedeMarcarIncumplida(): bool
    {
        return $this->sePuedeCambiar() && ! $this->inicio->isFuture();
    }

    /** "martes 15 de diciembre de 2026, 09:20". */
    public function cuando(): string
    {
        return $this->inicio->translatedFormat('l j \d\e F \d\e Y, H:i');
    }
}
