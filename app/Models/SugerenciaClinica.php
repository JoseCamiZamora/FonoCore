<?php

namespace App\Models;

use App\Support\Auditoria\DatoReservado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Lo que sugirió el sistema y lo que eligió la profesional en una regla (CLAUDE.md, regla 7; plan §4). La guarda
 * CerrarExamen, una por regla de la plantilla; no se modifica ni se borra.
 *
 * @property int $id
 * @property int $examen_id
 * @property string $regla Valor de App\Domain\Plantillas\Sugerencia
 * @property string|null $sugerido Null si faltaban datos para sugerir
 * @property string|null $elegido
 * @property string|null $detalle Por qué se sugirió
 * @property bool $parametros_simulados Se calculó con los cortes de prueba
 * @property CarbonImmutable $created_at
 * @property-read Examen $examen
 */
class SugerenciaClinica extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'sugerencias_clinicas';

    protected $fillable = ['regla', 'sugerido', 'elegido', 'detalle', 'parametros_simulados'];

    /**
     * Contenido clínico: el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'sugerido' => DatoReservado::class,
        'elegido' => DatoReservado::class,
        'detalle' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return [
            'parametros_simulados' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una sugerencia clínica guardada no se modifica.'));
        static::deleting(fn () => throw new LogicException('Una sugerencia clínica no se borra.'));
    }

    /** La profesional eligió otra opción distinta de la sugerida. */
    public function cambio(): bool
    {
        return $this->sugerido !== null && $this->sugerido !== $this->elegido;
    }

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }
}
