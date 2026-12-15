<?php

namespace App\Models;

use App\Domain\Voz\DominioVhi10;
use App\Enums\EstadoExamen;
use App\Support\Auditoria\DatoReservado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Respuesta a una pregunta del VHI-10 (HC-F4-01), de 0 a 4. El texto de la pregunta está en la versión de la
 * plantilla con que se hizo el examen. Solo cambia mientras la historia está abierta.
 *
 * @property int $id
 * @property int $examen_id
 * @property int $item Pregunta, de 1 a 10
 * @property DominioVhi10 $dominio
 * @property int $puntaje
 * @property-read Examen $examen
 */
class RespuestaVhi10 extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'vhi10_respuestas';

    protected $fillable = ['item', 'dominio', 'puntaje'];

    /**
     * Contenido clínico: el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = ['puntaje' => DatoReservado::class];

    protected function casts(): array
    {
        return ['item' => 'integer', 'dominio' => DominioVhi10::class, 'puntaje' => 'integer'];
    }

    protected static function booted(): void
    {
        $abierta = function (RespuestaVhi10 $fila) {
            if (Examen::whereKey($fila->examen_id)->toBase()->value('estado') !== EstadoExamen::EnProceso->value) {
                throw new LogicException('El VHI-10 solo cambia mientras la historia está abierta.');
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
