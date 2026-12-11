<?php

namespace App\Models\Catalogos;

/**
 * Rango salarial del trabajador en la orden (catálogo interno, HC-F1-05).
 */
class RangoSalarial extends Catalogo
{
    protected $table = 'rangos_salariales';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
