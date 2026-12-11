<?php

namespace App\Models;

use Database\Factories\EmpresaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Empresa donde trabaja el paciente y convenio o usuaria de una orden.
 *
 * "activo" no es asignable en bloque: solo lo cambia la acción CambiarEstadoEmpresa.
 * El filtro de activas se aplica en listados y buscadores, nunca en las relaciones:
 * una orden vieja sigue mostrando su empresa aunque hoy esté inactiva (plan §4.3).
 *
 * @property int $id
 * @property string $razon_social
 * @property string $nit
 * @property string $representante_legal
 * @property string $telefono
 * @property string $direccion
 * @property bool $activo
 */
class Empresa extends Model implements Auditable
{
    use AuditableTrait;

    /** @use HasFactory<EmpresaFactory> */
    use HasFactory;

    protected $fillable = ['razon_social', 'nit', 'representante_legal', 'telefono', 'direccion'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeActivas(Builder $query): void
    {
        $query->where('activo', true);
    }

    /**
     * Busca por inicio del NIT ("900") o por fragmento de la razón social sin tildes ni mayúsculas.
     *
     * @param  Builder<self>  $query
     */
    public function scopeBuscar(Builder $query, string $texto): void
    {
        $texto = trim($texto);

        if ($texto === '') {
            return;
        }

        $escapado = addcslashes($texto, '\\%_');
        $digitos = preg_replace('/[.\s]/', '', $texto);

        $query->where(function (Builder $q) use ($escapado, $digitos) {
            $q->whereRaw('f_unaccent(lower(razon_social)) like f_unaccent(lower(?))', ['%'.$escapado.'%']);

            if ($digitos !== null && ctype_digit($digitos)) {
                $q->orWhere('nit', 'like', $digitos.'%');
            }
        });
    }
}
