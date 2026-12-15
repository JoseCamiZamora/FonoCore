<?php

namespace App\Domain\Plantillas;

/**
 * Deja las respuestas en la forma que se guarda: solo los campos de la plantilla, en su orden, sin espacios
 * sobrantes ni vacíos, y los números como número. No decide si un valor es válido: eso lo hace ReglasValidacion.
 */
final class Respuestas
{
    /**
     * @param  array<array-key, mixed>  $respuestas
     * @return array<string, mixed>
     */
    public static function limpiar(Plantilla $plantilla, array $respuestas): array
    {
        return self::limpiarCampos(array_values($plantilla->campos), $respuestas);
    }

    /**
     * Quita las respuestas de campos condicionales que ya no aplican ("Otro, ¿cuál?" cuando ya no es "Otro").
     *
     * @param  array<string, mixed>  $respuestas
     * @return array<string, mixed>
     */
    public static function soloLasQueAplican(Plantilla $plantilla, array $respuestas): array
    {
        return array_filter($respuestas, fn (string $clave) => $plantilla->campos[$clave]->aplica($respuestas), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param  list<Campo>  $campos
     * @param  array<array-key, mixed>  $valores
     * @return array<string, mixed>
     */
    private static function limpiarCampos(array $campos, array $valores): array
    {
        $limpias = [];

        foreach ($campos as $campo) {
            $valor = self::valor($campo, $valores[$campo->clave] ?? null);

            if ($valor !== null && $valor !== '' && $valor !== []) {
                $limpias[$campo->clave] = $valor;
            }
        }

        return $limpias;
    }

    private static function valor(Campo $campo, mixed $valor): mixed
    {
        if (is_string($valor)) {
            $valor = trim($valor);
        }

        if ($campo->tipo === TipoCampo::Filas) {
            return is_array($valor)
                ? array_values(array_filter(array_map(fn ($fila) => self::limpiarCampos($campo->columnas, (array) $fila), $valor)))
                : null;
        }

        if ($campo->tipo === TipoCampo::Casillas) {
            // En el orden de la plantilla; lo que no sea una opción queda al final, para que la validación lo rechace.
            $elegidas = is_array($valor) ? array_filter($valor, 'is_string') : [];

            return array_values(array_unique([...array_intersect(array_keys($campo->opciones), $elegidas), ...array_values($elegidas)]));
        }

        if ($campo->tipo === TipoCampo::Numero && is_numeric($valor)) {
            $numero = $valor + 0;

            return is_float($numero) && floor($numero) === $numero && abs($numero) < PHP_INT_MAX ? (int) $numero : $numero;
        }

        return $valor;
    }
}
