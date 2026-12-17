<?php

namespace App\Models\Catalogos;

/**
 * Catálogo cargado desde una fuente oficial con "php artisan catalogos:importar".
 */
abstract class CatalogoOficial extends Catalogo
{
    protected $fillable = ['codigo', 'nombre', 'activo'];

    /**
     * Opciones propias de FonoCore que no vienen en la fuente oficial: código => nombre. Las crea CatalogosBaseSeeder
     * con es_del_sistema, y la importación oficial no las toca ni las desactiva. Solo en tablas con esa columna.
     *
     * @return array<string, string>
     */
    public static function opcionesDelSistema(): array
    {
        return [];
    }

    protected function casts(): array
    {
        return parent::casts() + [
            'importado_en' => 'immutable_datetime',
        ];
    }
}
