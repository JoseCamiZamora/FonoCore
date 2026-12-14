<?php

namespace App\Models;

use Database\Factories\ProfesionalFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Datos profesionales de una usuaria que diligencia y firma la HC (HC-F1-03).
 * "activo" y la firma solo los cambian las Acciones.
 *
 * @property int $id
 * @property int $usuario_id
 * @property string $registro_profesional
 * @property string $especialidad
 * @property string|null $firma_ruta
 * @property string|null $firma_sha256
 * @property bool $activo
 * @property-read User $usuario
 */
class Profesional extends Model implements Auditable
{
    use AuditableTrait;

    /** @use HasFactory<ProfesionalFactory> */
    use HasFactory;

    protected $table = 'profesionales';

    protected $fillable = ['registro_profesional', 'especialidad'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /**
     * Las que pueden recibir citas: activas y con su usuario activo.
     *
     * @param  Builder<self>  $query
     */
    public function scopeQueAtienden(Builder $query): void
    {
        $query->where('activo', true)->whereHas('usuario', fn ($q) => $q->where('activo', true));
    }

    public function datosCompletos(): bool
    {
        return $this->registro_profesional !== '' && $this->especialidad !== '' && $this->firma_ruta !== null;
    }
}
