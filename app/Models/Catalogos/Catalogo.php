<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Base de todos los catálogos: activos/inactivos y búsqueda por código o nombre sin tildes.
 * Las ediciones manuales (Super admin) quedan auditadas; las importaciones masivas no pasan
 * por Eloquent y se rastrean con fuente, version_fuente e importado_en.
 *
 * @property int $id
 * @property string $codigo
 * @property string $nombre
 * @property bool $activo
 */
abstract class Catalogo extends Model implements Auditable
{
    use AuditableTrait;

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /** @param  Builder<static>  $query */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /**
     * Busca por inicio de código ("H83") o por nombres que tengan todas las palabras, en cualquier orden, ignorando
     * mayúsculas y tildes ("profesor secundaria" encuentra "Profesor de educación básica secundaria").
     *
     * @param  Builder<static>  $query
     */
    public function scopeBuscar(Builder $query, string $texto): void
    {
        $texto = trim($texto);

        if ($texto === '') {
            return;
        }

        $escapar = fn (string $t) => addcslashes($t, '\\%_');
        $palabras = preg_split('/\s+/u', $texto) ?: [$texto];

        $query->where(function (Builder $q) use ($texto, $palabras, $escapar) {
            $q->where('codigo', 'like', mb_strtoupper($escapar($texto)).'%')
                ->orWhere(function (Builder $q) use ($palabras, $escapar) {
                    foreach ($palabras as $palabra) {
                        $q->whereRaw('f_unaccent(lower(nombre)) like f_unaccent(lower(?))', ['%'.$escapar($palabra).'%']);
                    }
                });
        });
    }
}
