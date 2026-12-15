<?php

namespace App\Models;

use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Equivalencia propia de un código CIE-10 a uno CIE-11 (HC-F3-04; decisión del 14 de diciembre de 2026). No viene
 * de las tablas de la OMS: se aprende la primera vez que la profesional cierra una historia con ese par
 * ("aprendida"), o la registra el Super admin ("administrador"). Al elegir una CIE-10 se propone la CIE-11, y la
 * profesional la puede cambiar. Se desactiva, nunca se borra.
 *
 * @property int $id
 * @property int $cie10_id
 * @property int $cie11_id
 * @property string $origen aprendida | administrador
 * @property int|null $usuario_id
 * @property bool $activo
 * @property-read Cie10 $cie10
 * @property-read Cie11 $cie11
 * @property-read User|null $usuario
 */
class EquivalenciaCie extends Model implements Auditable
{
    use AuditableTrait;

    public const APRENDIDA = 'aprendida';

    public const ADMINISTRADOR = 'administrador';

    protected $table = 'equivalencias_cie';

    protected $fillable = ['cie10_id', 'cie11_id'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Las equivalencias no se borran: se desactivan.'));
    }

    /** La CIE-11 que se propone para esa CIE-10, si hay una equivalencia activa. */
    public static function propuestaPara(int $cie10Id): ?int
    {
        $id = self::where('cie10_id', $cie10Id)->where('activo', true)->value('cie11_id');

        return $id === null ? null : (int) $id;
    }

    /** @return BelongsTo<Cie10, $this> */
    public function cie10(): BelongsTo
    {
        return $this->belongsTo(Cie10::class);
    }

    /** @return BelongsTo<Cie11, $this> */
    public function cie11(): BelongsTo
    {
        return $this->belongsTo(Cie11::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
