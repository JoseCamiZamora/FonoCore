<?php

namespace App\Models\Catalogos;

/**
 * Fuente de la exposición a riesgo declarada en la orden: desconoce, trabajador o empresa (catálogo interno, HC-F1-05).
 */
class FuenteExposicion extends Catalogo
{
    protected $table = 'fuentes_exposicion';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
