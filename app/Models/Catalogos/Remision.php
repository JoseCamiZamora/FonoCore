<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quién se puede remitir desde un tipo de examen (HC-F4-01). Catálogo interno: lo edita el Super admin en
 * /admin/catalogos. Con pide_destino («Otra»), la profesional escribe a quién remite (HC-F5-01).
 *
 * @property int $tipo_examen_id
 * @property int $orden
 * @property bool $pide_destino
 * @property-read TipoExamen $tipoExamen
 */
class Remision extends Catalogo
{
    protected $table = 'remisiones';

    protected $fillable = ['codigo', 'nombre', 'tipo_examen_id', 'orden', 'activo', 'pide_destino'];

    protected $attributes = ['pide_destino' => false];

    protected function casts(): array
    {
        return parent::casts() + ['pide_destino' => 'boolean'];
    }

    /** @return BelongsTo<TipoExamen, $this> */
    public function tipoExamen(): BelongsTo
    {
        return $this->belongsTo(TipoExamen::class);
    }
}
