<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Audiometría base de un trabajador (HC-F3-03; plan §3.7): la de un examen cerrado con la que se comparan las
 * siguientes. Una sola vigente por paciente; cambiarla es CambiarAudiometriaBase, que deja la anterior con la fecha
 * y la que la reemplazó. No se borra.
 *
 * @property int $id
 * @property int $paciente_id
 * @property int $examen_id
 * @property bool $vigente
 * @property CarbonImmutable $vigente_desde
 * @property CarbonImmutable|null $reemplazada_en
 * @property int|null $reemplazada_por_id
 * @property-read Paciente $paciente
 * @property-read Examen $examen
 */
class AudiometriaBase extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'audiometria_base';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'vigente' => 'boolean',
            'vigente_desde' => 'immutable_datetime',
            'reemplazada_en' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // Solo cambia para quedar reemplazada: vigente a falso con la fecha, y después cuál la reemplazó.
        static::updating(function (AudiometriaBase $base) {
            $yaReemplazada = $base->getOriginal('vigente') === false;
            $soloQuienLaReemplazo = array_keys($base->getDirty()) === ['reemplazada_por_id'] && $base->getOriginal('reemplazada_por_id') === null;

            if ($base->isDirty(['paciente_id', 'examen_id', 'vigente_desde']) || ($yaReemplazada && ! $soloQuienLaReemplazo)) {
                throw new LogicException('Una audiometría base solo cambia para quedar reemplazada.');
            }
        });
        static::deleting(fn () => throw new LogicException('Las audiometrías base no se borran.'));
    }

    public static function vigenteDe(int $pacienteId): ?self
    {
        return self::where('paciente_id', $pacienteId)->where('vigente', true)->first();
    }

    /** @return BelongsTo<Paciente, $this> */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }
}
