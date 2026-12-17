<?php

namespace App\Models\Catalogos;

/**
 * Entidades promotoras de salud vigentes (listado del Ministerio de Salud), una fila por entidad.
 * regimen: contributivo, subsidiado o ambos. Los códigos del otro régimen y de movilidad son referencia.
 *
 * es_del_sistema marca las opciones propias de FonoCore que no están en el listado oficial ("No recuerda",
 * decisión del 10 de diciembre de 2026, y "Magisterio", del 17 de diciembre de 2026). La importación oficial no las toca ni las desactiva.
 *
 * @property bool $es_del_sistema
 */
class Eps extends CatalogoOficial
{
    public const CODIGO_NO_RECUERDA = 'NO-RECUERDA';

    public const CODIGO_MAGISTERIO = 'MAGISTERIO';

    protected $table = 'eps';

    protected $fillable = ['codigo', 'nombre', 'nit', 'regimen', 'codigos_alternos', 'codigos_movilidad', 'activo'];

    public static function opcionesDelSistema(): array
    {
        return [self::CODIGO_NO_RECUERDA => 'No recuerda', self::CODIGO_MAGISTERIO => 'Magisterio'];
    }

    protected function casts(): array
    {
        return parent::casts() + [
            'es_del_sistema' => 'boolean',
        ];
    }
}
