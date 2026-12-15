<?php

namespace App\Models;

use App\Enums\EstadoExamen;
use App\Support\Auditoria\DatoReservado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Un umbral de la audiometría (HC-F3-03): examen, oído, vía, frecuencia y nivel en dB, o "no respuesta". Solo lo
 * cambian GuardarBorrador y CerrarExamen, y solo mientras la historia está En proceso (CLAUDE.md, regla 1).
 *
 * @property int $id
 * @property int $examen_id
 * @property string $oido derecho | izquierdo
 * @property string $via aerea | osea
 * @property int $frecuencia
 * @property int|null $db
 * @property bool $enmascarado
 * @property bool $no_respuesta
 * @property-read Examen $examen
 */
class UmbralAudiometria extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'audiometria_umbrales';

    protected $fillable = ['oido', 'via', 'frecuencia', 'db', 'enmascarado', 'no_respuesta'];

    protected $attributes = ['via' => 'aerea', 'enmascarado' => false, 'no_respuesta' => false];

    /**
     * Contenido clínico: el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'db' => DatoReservado::class,
        'enmascarado' => DatoReservado::class,
        'no_respuesta' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return [
            'frecuencia' => 'integer',
            'db' => 'integer',
            'enmascarado' => 'boolean',
            'no_respuesta' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $abierta = function (UmbralAudiometria $umbral) {
            if (Examen::whereKey($umbral->examen_id)->toBase()->value('estado') !== EstadoExamen::EnProceso->value) {
                throw new LogicException('Los umbrales solo cambian mientras la historia está abierta.');
            }
        };

        static::saving($abierta);
        static::deleting($abierta);
    }

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }
}
