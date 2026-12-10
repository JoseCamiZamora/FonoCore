<?php

namespace App\Models\Catalogos;

/**
 * Énfasis de la evaluación (por ejemplo, Sistema Fonatorio).
 */
class Enfasis extends Catalogo
{
    protected $table = 'enfasis';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];
}
