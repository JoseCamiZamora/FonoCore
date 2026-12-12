<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Municipio, isla o área no municipalizada de la DIVIPOLA del DANE (código de 5 dígitos).
 * Es la "ciudad" del paciente.
 */
class Municipio extends CatalogoOficial
{
    protected $table = 'municipios';

    protected $fillable = ['codigo', 'nombre', 'departamento_id', 'activo'];

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }
}
