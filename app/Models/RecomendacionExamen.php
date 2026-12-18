<?php

namespace App\Models;

use App\Enums\EstadoExamen;
use App\Models\Catalogos\Recomendacion;
use App\Support\Auditoria\DatoReservado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Recomendación que la profesional marcó en un examen (HC-F3-04). Solo cambia mientras la historia está abierta.
 *
 * @property int $id
 * @property int $examen_id
 * @property int $recomendacion_id
 * @property string $nombre Como estaba en el catálogo al marcarla
 * @property-read Examen $examen
 * @property-read Recomendacion $recomendacion
 */
class RecomendacionExamen extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'examen_recomendaciones';

    protected $fillable = ['recomendacion_id'];

    /**
     * Qué se recomendó es parte de la historia: la auditoría guarda que cambió, no cuál (HC-F5-06).
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'recomendacion_id' => DatoReservado::class,
        'nombre' => DatoReservado::class,
    ];

    protected static function booted(): void
    {
        $abierta = function (RecomendacionExamen $fila) {
            if (Examen::whereKey($fila->examen_id)->toBase()->value('estado') !== EstadoExamen::EnProceso->value) {
                throw new LogicException('Las recomendaciones solo cambian mientras la historia está abierta.');
            }
        };

        static::creating(fn (RecomendacionExamen $fila) => $fila->setAttribute('nombre', $fila->recomendacion->nombre));
        static::saving($abierta);
        static::deleting($abierta);
    }

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }

    /** @return BelongsTo<Recomendacion, $this> */
    public function recomendacion(): BelongsTo
    {
        return $this->belongsTo(Recomendacion::class);
    }
}
