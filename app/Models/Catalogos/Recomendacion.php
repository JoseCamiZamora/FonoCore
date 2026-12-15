<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recomendación de un tipo de examen (HC-F3-04). Catálogo interno: lo edita el Super admin en /admin/catalogos.
 * Las que marca la profesional salen en el certificado de la empresa solo si tienen en_certificado (HC-F5-01): las
 * que dejan ver un hallazgo clínico no deben salir.
 *
 * @property int $tipo_examen_id
 * @property int $orden
 * @property bool $en_certificado
 * @property-read TipoExamen $tipoExamen
 */
class Recomendacion extends Catalogo
{
    protected $table = 'recomendaciones';

    protected $fillable = ['codigo', 'nombre', 'tipo_examen_id', 'orden', 'activo', 'en_certificado'];

    protected $attributes = ['en_certificado' => true];

    protected function casts(): array
    {
        return parent::casts() + ['en_certificado' => 'boolean'];
    }

    /** @return BelongsTo<TipoExamen, $this> */
    public function tipoExamen(): BelongsTo
    {
        return $this->belongsTo(TipoExamen::class);
    }
}
