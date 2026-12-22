<?php

namespace App\Models;

use App\Support\Auditoria\DatoReservado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Texto que una profesional repite en sus historias (HC-F5-08). Es solo suyo y de un campo. Al usarlo se inserta una
 * copia: borrarlo no cambia ninguna historia. Lo crean y lo borran las Acciones de App\Actions\Frases.
 *
 * @property int $id
 * @property int $profesional_id
 * @property string $campo Clave del campo de la plantilla, o MOTIVO_REMISION
 * @property string $texto
 * @property-read Profesional $profesional
 */
class FraseGuardada extends Model implements Auditable
{
    use AuditableTrait;

    /** El motivo de una remisión no es un campo de la plantilla: va en su componente. */
    public const MOTIVO_REMISION = 'motivo_remision';

    public const MAX_TEXTO = 1000;

    public const MAX_POR_CAMPO = 50;

    protected $table = 'frases_guardadas';

    protected $fillable = ['campo', 'texto'];

    /**
     * Texto libre de la historia: el Super admin ve la auditoría.
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'texto' => DatoReservado::class,
    ];

    /** @return BelongsTo<Profesional, $this> */
    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }
}
