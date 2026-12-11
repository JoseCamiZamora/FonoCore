<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Departamento de la DIVIPOLA del DANE (código de 2 dígitos).
 */
class Departamento extends CatalogoOficial
{
    protected $table = 'departamentos';

    /** @return HasMany<Municipio, $this> */
    public function municipios(): HasMany
    {
        return $this->hasMany(Municipio::class);
    }
}
