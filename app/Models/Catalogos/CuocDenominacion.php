<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Denominación ocupacional de la CUOC (por ejemplo, "01100.002 Almirante de la Armada Nacional").
 * Sirve para encontrar la ocupación por el nombre con que la empresa llama al cargo.
 */
class CuocDenominacion extends CatalogoOficial
{
    protected $table = 'cuoc_denominaciones';

    protected $fillable = ['codigo', 'nombre', 'cuoc_id', 'activo'];

    /** @return BelongsTo<Cuoc, $this> */
    public function ocupacion(): BelongsTo
    {
        return $this->belongsTo(Cuoc::class, 'cuoc_id');
    }
}
