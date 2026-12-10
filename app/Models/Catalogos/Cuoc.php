<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Clasificación Única de Ocupaciones para Colombia (DANE, Decreto 654 de 2021): ocupación del trabajador.
 * Cada ocupación (código de 5 dígitos) tiene varias denominaciones con las que se busca.
 */
class Cuoc extends CatalogoOficial
{
    protected $table = 'cuoc';

    /** @return HasMany<CuocDenominacion, $this> */
    public function denominaciones(): HasMany
    {
        return $this->hasMany(CuocDenominacion::class);
    }
}
