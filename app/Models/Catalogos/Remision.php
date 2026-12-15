<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quién se puede remitir desde un tipo de examen (HC-F4-01). Catálogo interno: lo edita el Super admin en
 * /admin/catalogos.
 *
 * @property int $tipo_examen_id
 * @property int $orden
 * @property-read TipoExamen $tipoExamen
 */
class Remision extends Catalogo
{
    protected $table = 'remisiones';

    protected $fillable = ['codigo', 'nombre', 'tipo_examen_id', 'orden', 'activo'];

    /** @return BelongsTo<TipoExamen, $this> */
    public function tipoExamen(): BelongsTo
    {
        return $this->belongsTo(TipoExamen::class);
    }
}
