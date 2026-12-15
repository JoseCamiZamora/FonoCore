<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Audiómetro con su calibración (HC-F3-03). Lo administra el Super admin en /admin/equipos; se desactiva, nunca se
 * borra, porque las historias guardan con cuál se hicieron.
 *
 * @property int $id
 * @property string $nombre
 * @property string $serie
 * @property CarbonImmutable $calibrado_en
 * @property CarbonImmutable $vence_en
 * @property bool $activo
 */
class Equipo extends Model implements Auditable
{
    use AuditableTrait;

    protected $fillable = ['nombre', 'serie', 'calibrado_en', 'vence_en'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return [
            'calibrado_en' => 'immutable_date',
            'vence_en' => 'immutable_date',
            'activo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Los equipos no se borran: se desactivan.'));
    }

    /** @param  Builder<self>  $query */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /** La calibración ya no cubre ese día (el día del vencimiento todavía vale). */
    public function calibracionVencida(?CarbonImmutable $dia = null): bool
    {
        return $this->vence_en->lt(($dia ?? CarbonImmutable::today())->startOfDay());
    }

    public function descripcion(): string
    {
        return "{$this->nombre} · serie {$this->serie}";
    }
}
