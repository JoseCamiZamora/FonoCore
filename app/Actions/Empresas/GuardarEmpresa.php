<?php

namespace App\Actions\Empresas;

use App\Models\Empresa;
use App\Support\Empresas\DatosEmpresa;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Base de CrearEmpresa y ActualizarEmpresa: limpia, valida y guarda en una transacción.
 * Valida otra vez aunque el formulario ya lo haya hecho: la Acción no confía en quien la llama
 * (pantalla, ventana rápida o importación). Si dos personas guardan el mismo NIT a la vez,
 * el índice único de la base gana y el error vuelve como error de validación del NIT.
 */
abstract class GuardarEmpresa
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    protected function guardar(Empresa $empresa, array $datos): Empresa
    {
        $limpios = DatosEmpresa::normalizar($datos);

        Validator::make(
            $limpios,
            DatosEmpresa::reglas($empresa->exists ? $empresa : null),
            DatosEmpresa::mensajes(),
            DatosEmpresa::atributos(),
        )->validate();

        try {
            return DB::transaction(function () use ($empresa, $limpios) {
                $empresa->fill($limpios)->save();

                return $empresa;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nit' => DatosEmpresa::mensajes()['nit.unique']]);
        }
    }
}
