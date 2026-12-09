<?php

namespace App\Models\Catalogos;

/**
 * Catálogo cargado desde una fuente oficial con "php artisan catalogos:importar".
 */
abstract class CatalogoOficial extends Catalogo
{
    protected $fillable = ['codigo', 'nombre', 'activo'];

    protected function casts(): array
    {
        return parent::casts() + [
            'importado_en' => 'immutable_datetime',
        ];
    }
}
