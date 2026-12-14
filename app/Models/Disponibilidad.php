<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DisponibilidadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Espacio en que una profesional atiende (HC-F2-01). Se divide en bloques de "duracion_minutos", y en cada
 * bloque cabe una cita. Lo crean, editan y quitan las Acciones de App\Actions\Agenda.
 *
 * @property int $id
 * @property int $profesional_id
 * @property CarbonImmutable $inicio
 * @property CarbonImmutable $fin
 * @property int $duracion_minutos
 * @property-read Profesional $profesional
 */
class Disponibilidad extends Model implements Auditable
{
    use AuditableTrait;

    /** @use HasFactory<DisponibilidadFactory> */
    use HasFactory;

    protected $table = 'disponibilidades';

    protected $fillable = ['inicio', 'fin', 'duracion_minutos'];

    protected function casts(): array
    {
        return [
            'inicio' => 'immutable_datetime',
            'fin' => 'immutable_datetime',
            'duracion_minutos' => 'integer',
        ];
    }

    /** @return BelongsTo<Profesional, $this> */
    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    /**
     * Los que se cruzan con un rango de horas (tocarse en el borde no es cruzarse).
     *
     * @param  Builder<self>  $query
     */
    public function scopeEntre(Builder $query, CarbonImmutable $desde, CarbonImmutable $hasta): void
    {
        $query->where('inicio', '<', $hasta)->where('fin', '>', $desde);
    }
}
