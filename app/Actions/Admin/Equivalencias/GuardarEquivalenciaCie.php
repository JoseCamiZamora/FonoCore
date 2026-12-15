<?php

namespace App\Actions\Admin\Equivalencias;

use App\Models\EquivalenciaCie;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Registra o corrige una equivalencia CIE-10 → CIE-11 propia (HC-F3-04). Queda como "administrador", con quién la
 * guardó; las historias ya cerradas no cambian, porque guardan los dos códigos que se eligieron.
 */
class GuardarEquivalenciaCie
{
    /**
     * @param  array<string, mixed>  $datos  cie10_id y cie11_id
     *
     * @throws ValidationException
     */
    public function __invoke(?EquivalenciaCie $equivalencia, array $datos, User $usuario): EquivalenciaCie
    {
        $limpios = [
            'cie10_id' => filter_var($datos['cie10_id'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            'cie11_id' => filter_var($datos['cie11_id'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
        ];

        Validator::make($limpios, [
            'cie10_id' => ['required', 'integer', Rule::exists('cie10', 'id')->where('activo', true), Rule::unique('equivalencias_cie', 'cie10_id')->ignore($equivalencia?->id)],
            'cie11_id' => ['required', 'integer', Rule::exists('cie11', 'id')->where('activo', true)],
        ], [
            'cie10_id.unique' => 'Esa CIE-10 ya tiene equivalencia: búsquela en la lista y edítela.',
            'cie10_id.required' => 'Elija la CIE-10.',
            'cie11_id.required' => 'Elija la CIE-11.',
        ], ['cie10_id' => 'CIE-10', 'cie11_id' => 'CIE-11'])->validate();

        $equivalencia ??= new EquivalenciaCie;
        $equivalencia->forceFill($limpios + ['origen' => EquivalenciaCie::ADMINISTRADOR, 'usuario_id' => $usuario->id])->save();

        return $equivalencia;
    }
}
