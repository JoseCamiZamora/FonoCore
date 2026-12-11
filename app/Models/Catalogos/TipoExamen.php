<?php

namespace App\Models\Catalogos;

/**
 * Examen que se puede pedir en una orden (Tamiz, Voz), con su especialidad.
 * Cada tipo de examen tendrá sus plantillas versionadas (F3).
 */
class TipoExamen extends Catalogo
{
    protected $table = 'tipos_examen';

    protected $fillable = ['codigo', 'nombre', 'especialidad', 'orden', 'activo'];
}
