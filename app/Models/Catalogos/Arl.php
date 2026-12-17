<?php

namespace App\Models\Catalogos;

/**
 * Administradoras de riesgos laborales.
 *
 * @property bool $es_del_sistema Opción propia de FonoCore ("Régimen de excepción"), como en Eps.
 */
class Arl extends CatalogoOficial
{
    public const CODIGO_REGIMEN_EXCEPCION = 'REGIMEN-EXCEPCION';

    protected $table = 'arl';

    protected $fillable = ['codigo', 'nombre', 'nit', 'activo'];

    public static function opcionesDelSistema(): array
    {
        return [self::CODIGO_REGIMEN_EXCEPCION => 'Régimen de excepción'];
    }

    protected function casts(): array
    {
        return parent::casts() + [
            'es_del_sistema' => 'boolean',
        ];
    }
}
