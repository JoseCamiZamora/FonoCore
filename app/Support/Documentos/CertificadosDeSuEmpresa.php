<?php

namespace App\Support\Documentos;

use App\Models\DocumentoExamen;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Un usuario ligado a una empresa solo encuentra los certificados de esa empresa (plan §3.3; CLAUDE.md, regla 4), en
 * cualquier consulta: si una pantalla olvidara filtrar, los demás documentos no existen para él.
 *
 * @implements Scope<DocumentoExamen>
 */
class CertificadosDeSuEmpresa implements Scope
{
    /**
     * @param  Builder<covariant DocumentoExamen>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $usuario = Auth::user();

        if ($usuario instanceof User && $usuario->empresa_id !== null) {
            DocumentoExamen::filtrarParaEmpresa($builder, $usuario->empresa_id);
        }
    }
}
