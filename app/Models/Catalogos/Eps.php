<?php

namespace App\Models\Catalogos;

/**
 * Entidades promotoras de salud vigentes (listado del Ministerio de Salud), una fila por entidad.
 * regimen: contributivo, subsidiado o ambos. Los códigos del otro régimen y de movilidad son referencia.
 */
class Eps extends CatalogoOficial
{
    protected $table = 'eps';

    protected $fillable = ['codigo', 'nombre', 'nit', 'regimen', 'codigos_alternos', 'codigos_movilidad', 'activo'];
}
