<?php

namespace App\Models;

use App\Enums\EstadoExamen;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\TipoExamen;
use App\Support\Auditoria\DatoReservado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Examen de una orden (HC-F1-05; plan §3.6 y §4). Nace en estado Asignado y sin cita; la cita
 * se la ponen las Acciones de App\Actions\Agenda (HC-F2-01). La plantilla, las respuestas y el PDF llegan en F3.
 *
 * Protecciones del modelo (CLAUDE.md, regla 1, y §5):
 * - Un examen Cerrado nunca se modifica: las correcciones van como notas aclaratorias (F3).
 * - El estado solo cambia por las transiciones de EstadoExamen::puedeTransicionarA().
 * Las otras dos capas de la regla 1 son la Policy y las Acciones.
 *
 * @property int $id
 * @property int $orden_id
 * @property int $tipo_examen_id
 * @property int $enfasis_id
 * @property EstadoExamen $estado
 * @property int|null $profesional_id
 * @property int|null $cita_id
 * @property string|null $motivo_cancelacion
 * @property-read Orden $orden
 * @property-read TipoExamen $tipoExamen
 * @property-read Enfasis $enfasis
 * @property-read Profesional|null $profesional
 * @property-read Cita|null $cita
 */
class Examen extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'examenes';

    protected $fillable = ['tipo_examen_id', 'enfasis_id'];

    protected $attributes = [
        'estado' => 'asignado',
    ];

    /**
     * Texto libre que puede decir algo de la salud del trabajador; el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'motivo_cancelacion' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoExamen::class,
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
        });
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
