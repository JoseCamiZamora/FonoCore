<?php

namespace App\Support\Catalogos\Convertidores;

use App\Support\Catalogos\LectorXlsx;
use RuntimeException;

/**
 * CIE-10 de SISPRO (Ministerio de Salud): Excel exportado desde la tabla de referencia "CIE10"
 * (columnas Tabla, Codigo, Nombre, Descripcion, Habilitado...). Toma solo los códigos habilitados.
 * Los códigos de SISPRO tienen 4 caracteres ("H833"; los de 3 se completan con X, "I10X").
 */
final class ConvertidorCie10Sispro implements Convertidor
{
    public function convertir(string $rutaOrigen): array
    {
        $cadenas = LectorXlsx::existeEntrada($rutaOrigen, 'xl/sharedStrings.xml')
            ? LectorXlsx::entrada($rutaOrigen, 'xl/sharedStrings.xml')
            : null;

        return ['cie10.csv' => $this->desdeHoja(LectorXlsx::entrada($rutaOrigen, 'xl/worksheets/sheet1.xml'), $cadenas)];
    }

    /**
     * @return list<array<string, string>>
     */
    public function desdeHoja(string $xmlHoja, ?string $xmlCadenas): array
    {
        $filas = LectorXlsx::filasDeHoja($xmlHoja, $xmlCadenas);
        $posicion = array_flip(array_map('trim', array_shift($filas) ?? []));

        foreach (['Tabla', 'Codigo', 'Nombre', 'Habilitado'] as $columna) {
            if (! isset($posicion[$columna])) {
                throw new RuntimeException("El Excel de SISPRO no tiene la columna \"{$columna}\".");
            }
        }

        $resultado = [];
        foreach ($filas as $numero => $fila) {
            $valor = fn (string $columna): string => trim($fila[$posicion[$columna]] ?? '');

            if ($valor('Tabla') !== 'CIE10') {
                throw new RuntimeException('Fila '.($numero + 2).': el archivo no es la tabla de referencia CIE10 de SISPRO.');
            }
            if (strcasecmp($valor('Habilitado'), 'SI') !== 0) {
                continue;
            }

            $resultado[] = ['codigo' => $valor('Codigo'), 'nombre' => $valor('Nombre')];
        }

        return $resultado;
    }
}
