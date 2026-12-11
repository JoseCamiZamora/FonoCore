<?php

namespace App\Support\Empresas;

use App\Models\Empresa;
use Illuminate\Validation\Rule;

/**
 * Limpieza y reglas de los cinco campos de una empresa, en un solo lugar.
 * Las usan el formulario (Livewire), las Acciones y la importación por Excel (HC-F1-07).
 */
final class DatosEmpresa
{
    public const CAMPOS = ['razon_social', 'nit', 'representante_legal', 'telefono', 'direccion'];

    /**
     * Quita espacios sobrantes y, del NIT, los puntos y espacios con que suele escribirse
     * ("900.123.456" → "900123456"). Un guion con dígito de verificación NO se quita: la regla
     * lo rechaza y le pide al usuario el NIT sin él, para no adivinar qué parte es el número.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, string>
     */
    public static function normalizar(array $datos): array
    {
        $limpios = [];

        foreach (self::CAMPOS as $campo) {
            $valor = $datos[$campo] ?? '';
            $valor = is_scalar($valor) ? (string) $valor : '';
            $valor = trim((string) preg_replace('/\s+/u', ' ', $valor));

            if ($campo === 'nit') {
                $valor = str_replace(['.', ' '], '', $valor);
            }

            $limpios[$campo] = $valor;
        }

        return $limpios;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function reglas(?Empresa $ignorar = null): array
    {
        $min = (int) config('empresas.nit_min_digitos');
        $max = (int) config('empresas.nit_max_digitos');

        return [
            'razon_social' => ['required', 'string', 'max:200'],
            'nit' => [
                'required', 'string', 'regex:/^[0-9]+$/', "digits_between:{$min},{$max}",
                Rule::unique('empresas', 'nit')->ignore($ignorar),
            ],
            'representante_legal' => ['required', 'string', 'max:150'],
            'telefono' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\- ]{7,}$/'],
            'direccion' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'nit.regex' => 'Escriba solo los dígitos del NIT, sin dígito de verificación.',
            'nit.unique' => 'Ya existe una empresa con este NIT.',
            'telefono.regex' => 'Escriba un teléfono de al menos 7 dígitos (se permiten espacios, guiones, paréntesis y +).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function atributos(): array
    {
        return [
            'razon_social' => 'razón social',
            'nit' => 'NIT',
            'representante_legal' => 'representante legal',
            'telefono' => 'teléfono',
            'direccion' => 'dirección',
        ];
    }
}
