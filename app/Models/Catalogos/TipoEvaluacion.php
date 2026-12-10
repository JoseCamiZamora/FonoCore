<?php

namespace App\Models\Catalogos;

/**
 * Tipo de evaluación ocupacional (pre-ingreso, periódico, egreso...).
 */
class TipoEvaluacion extends Catalogo
{
    protected $table = 'tipos_evaluacion';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
