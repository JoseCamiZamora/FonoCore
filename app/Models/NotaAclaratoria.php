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
 * Corrección de una historia cerrada (HC-F3-01; CLAUDE.md, regla 1): quién, cuándo, por qué y qué aclara. La crea
 * la Acción AgregarNotaAclaratoria; no se edita ni se borra.
 *
 * @property int $id
 * @property int $examen_id
 * @property int $usuario_id
 * @property string $motivo
 * @property string $texto
 * @property CarbonImmutable $created_at
 * @property-read Examen $examen
 * @property-read User $usuario
 */
class NotaAclaratoria extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'notas_aclaratorias';

    protected $fillable = ['motivo', 'texto'];

    /**
     * Contenido clínico: el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'motivo' => DatoReservado::class,
        'texto' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una nota aclaratoria no se modifica: agregue otra.'));
        static::deleting(fn () => throw new LogicException('Una nota aclaratoria no se borra.'));
    }

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
