<?php

namespace App\Models;

use App\Enums\EstadoExamen;
use App\Models\Catalogos\Remision;
use App\Support\Auditoria\DatoReservado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Remisión que la profesional marcó en un examen, con su motivo (HC-F4-01). Solo cambia mientras la historia está
 * abierta. El certificado de la empresa muestra a quién se remite, nunca el motivo (CLAUDE.md, regla 4).
 *
 * @property int $id
 * @property int $examen_id
 * @property int $remision_id
 * @property string $nombre Como estaba en el catálogo al marcarla
 * @property string|null $destino A quién, si la remisión es a «Otra»; sale en el certificado
 * @property string|null $motivo Puede faltar en un borrador
 * @property-read Examen $examen
 * @property-read Remision $remision
 */
class RemisionExamen extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'examen_remisiones';

    protected $fillable = ['remision_id', 'destino', 'motivo'];

    /**
     * Contenido clínico: el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'remision_id' => DatoReservado::class,
        'nombre' => DatoReservado::class,
        'destino' => DatoReservado::class,
        'motivo' => DatoReservado::class,
    ];

    protected static function booted(): void
    {
        $abierta = function (RemisionExamen $fila) {
            if (Examen::whereKey($fila->examen_id)->toBase()->value('estado') !== EstadoExamen::EnProceso->value) {
                throw new LogicException('Las remisiones solo cambian mientras la historia está abierta.');
            }
        };

        static::creating(fn (RemisionExamen $fila) => $fila->setAttribute('nombre', $fila->remision->nombre));
        static::saving($abierta);
        static::deleting($abierta);
    }

    /** A quién se remite, como se lee en la historia y en el certificado. */
    public function aQuien(): string
    {
        return $this->destino ?? $this->nombre;
    }

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }

    /** @return BelongsTo<Remision, $this> */
    public function remision(): BelongsTo
    {
        return $this->belongsTo(Remision::class);
    }
}
