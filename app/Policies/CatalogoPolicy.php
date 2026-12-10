<?php

namespace App\Policies;

use App\Enums\Area;
use App\Enums\Permiso;
use App\Models\Catalogos\Catalogo;
use App\Models\User;

/**
 * Catálogos de referencia (CIE-10, CIUO-08, EPS, ARL, AFP, tipos de evaluación, énfasis).
 * Una sola Policy para todos: se registra sobre la clase base Catalogo.
 *
 * - Consultar: el área interna (registrador y profesional los usan al registrar y en la HC)
 *   y quien los administra.
 * - Crear y editar: solo "catalogos.gestionar" (Super admin).
 * - Borrar: nunca. Un código usado en una orden o un diagnóstico se inactiva, no se elimina.
 */
class CatalogoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return Area::Interna->permiteA($usuario)
            || $usuario->can(Permiso::GestionarCatalogos->value);
    }

    public function view(User $usuario, Catalogo $catalogo): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarCatalogos->value);
    }

    public function update(User $usuario, Catalogo $catalogo): bool
    {
        return $usuario->can(Permiso::GestionarCatalogos->value);
    }

    public function delete(User $usuario, Catalogo $catalogo): bool
    {
        return false;
    }

    public function restore(User $usuario, Catalogo $catalogo): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Catalogo $catalogo): bool
    {
        return false;
    }
}
