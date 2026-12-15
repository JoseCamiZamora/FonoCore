<?php

namespace App\Models;

use App\Enums\EstadoExamen;
use App\Enums\OrigenDiagnostico;
use App\Enums\TipoDiagnostico;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Support\Auditoria\DatoReservado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Un diagnóstico del examen (HC-F3-04): CIE-11 y CIE-10 (codificación dual durante la transición), tipo, origen y
 * observaciones. La posición 1 es el principal. Solo lo cambian GuardarBorrador y CerrarExamen, y solo mientras la
 * historia está En proceso (CLAUDE.md, regla 1).
 *
 * @property int $id
 * @property int $examen_id
 * @property int $posicion
 * @property int|null $cie11_id
 * @property int|null $cie10_id
 * @property TipoDiagnostico|null $tipo
 * @property OrigenDiagnostico|null $origen
 * @property string|null $observaciones
 * @property-read Examen $examen
 * @property-read Cie11|null $cie11
 * @property-read Cie10|null $cie10
 */
class Diagnostico extends Model implements Auditable
{
    use AuditableTrait;

    protected $fillable = ['posicion', 'cie11_id', 'cie10_id', 'tipo', 'origen', 'observaciones'];

    /**
     * Contenido clínico: el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'cie11_id' => DatoReservado::class,
        'cie10_id' => DatoReservado::class,
        'tipo' => DatoReservado::class,
        'origen' => DatoReservado::class,
        'observaciones' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return [
            'posicion' => 'integer',
            'tipo' => TipoDiagnostico::class,
            'origen' => OrigenDiagnostico::class,
        ];
    }

    protected static function booted(): void
    {
        $abierta = function (Diagnostico $diagnostico) {
            if (Examen::whereKey($diagnostico->examen_id)->toBase()->value('estado') !== EstadoExamen::EnProceso->value) {
                throw new LogicException('Los diagnósticos solo cambian mientras la historia está abierta.');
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

    /** @return BelongsTo<Cie11, $this> */
    public function cie11(): BelongsTo
    {
        return $this->belongsTo(Cie11::class);
    }

    /** @return BelongsTo<Cie10, $this> */
    public function cie10(): BelongsTo
    {
        return $this->belongsTo(Cie10::class);
    }
}
