<?php

namespace App\Models\Catalogos;

/**
 * Turno de trabajo de la orden (catálogo interno, HC-F1-05).
 */
class Turno extends Catalogo
{
    protected $table = 'turnos';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
