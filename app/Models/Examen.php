<?php

namespace App\Models;

use App\Enums\EstadoExamen;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\TipoExamen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Examen de una orden (HC-F1-05; plan §3.6 y §4). En esta fase solo nace en estado Asignado, sin cita;
 * la plantilla, las respuestas, la cita y el PDF llegan en F2 y F3.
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
 * @property-read Orden $orden
 * @property-read TipoExamen $tipoExamen
 * @property-read Enfasis $enfasis
 * @property-read Profesional|null $profesional
 */
class Examen extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'examenes';

    protected $fillable = ['tipo_examen_id', 'enfasis_id'];

    protected $attributes = [
        'estado' => 'asignado',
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
}
