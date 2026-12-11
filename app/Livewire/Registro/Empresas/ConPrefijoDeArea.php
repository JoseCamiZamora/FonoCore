<?php

namespace App\Livewire\Registro\Empresas;

use Livewire\Attributes\Locked;

/**
 * Las pantallas de empresas viven en dos áreas: interna (/empresas, Registrador y profesional)
 * y administración (/admin/empresas, Super admin). El prefijo de nombre de ruta se fija al montar,
 * según la ruta por la que se entró, para que los enlaces no saquen al usuario de su área.
 */
trait ConPrefijoDeArea
{
    #[Locked]
    public string $prefijo = '';

    protected function fijarPrefijoDeArea(): void
    {
        $this->prefijo = request()->routeIs('admin.*') ? 'admin.' : '';
    }

    protected function rutaEmpresas(string $nombre): string
    {
        return $this->prefijo.'empresas.'.$nombre;
    }
}
