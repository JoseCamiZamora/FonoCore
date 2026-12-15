<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recomendación de un tipo de examen (HC-F3-04). Catálogo interno: lo edita el Super admin en /admin/catalogos.
 * Las que marca la profesional salen en el certificado de la empresa (F5).
 *
 * @property int $tipo_examen_id
 * @property int $orden
 * @property-read TipoExamen $tipoExamen
 */
class Recomendacion extends Catalogo
{
    protected $table = 'recomendaciones';

    protected $fillable = ['codigo', 'nombre', 'tipo_examen_id', 'orden', 'activo'];

    /** @return BelongsTo<TipoExamen, $this> */
    public function tipoExamen(): BelongsTo
    {
        return $this->belongsTo(TipoExamen::class);
    }
}
