<?php

namespace App\Support\Catalogos\Convertidores;

use RuntimeException;

/**
 * DIVIPOLA del DANE: "DIVIPOLA - Códigos municipios" en el portal de datos abiertos
 * (https://www.datos.gov.co/d/gdxc-w37w), descargado como CSV.
 *
 * Columnas: Código Departamento, Nombre Departamento, Código Municipio, Nombre Municipio,
 * Tipo (Municipio / Isla / Área no municipalizada), longitud, Latitud.
 * Produce dos CSV: los departamentos y sus municipios, enlazados por el código del departamento.
 * Los nombres quedan como los publica el DANE (en mayúsculas); las coordenadas no se usan.
 */
final class ConvertidorDivipola implements Convertidor
{
    public function convertir(string $rutaOrigen): array
    {
        $contenido = file_get_contents($rutaOrigen);
        if ($contenido === false) {
            throw new RuntimeException("No se pudo leer {$rutaOrigen}.");
        }

        return $this->desdeCsv($contenido);
    }

    /**
     * @return array{'departamentos.csv': list<array<string, string>>, 'municipios.csv': list<array<string, string>>}
     */
    public function desdeCsv(string $contenido): array
    {
        $contenido = str_starts_with($contenido, "\xEF\xBB\xBF") ? substr($contenido, 3) : $contenido;
        if (! mb_check_encoding($contenido, 'UTF-8')) {
            throw new RuntimeException('La DIVIPOLA debe venir en UTF-8, como la publica datos.gov.co.');
        }

        $lineas = preg_split('/\r\n|\n|\r/', trim($contenido)) ?: [];
        $encabezado = array_map(fn ($c) => mb_strtolower(trim((string) $c)), str_getcsv((string) array_shift($lineas), ',', '"', ''));
        $posicion = [];
        foreach (['código departamento', 'nombre departamento', 'código municipio', 'nombre municipio'] as $columna) {
            $indice = array_search($columna, $encabezado, true);
            if ($indice === false) {
                throw new RuntimeException("La DIVIPOLA no tiene la columna \"{$columna}\"; revise si el DANE cambió el formato.");
            }
            $posicion[$columna] = $indice;
        }

        $departamentos = [];
        $municipios = [];

        foreach ($lineas as $numero => $linea) {
            if (trim($linea) === '') {
                continue;
            }

            $celdas = str_getcsv($linea, ',', '"', '');
            $valor = fn (string $columna): string => trim((string) ($celdas[$posicion[$columna]] ?? ''));
            $fila = $numero + 2;

            $codigoDepartamento = $valor('código departamento');
            $codigoMunicipio = $valor('código municipio');

            if (! preg_match('/^\d{2}$/', $codigoDepartamento) || ! preg_match('/^\d{5}$/', $codigoMunicipio)) {
                throw new RuntimeException("Fila {$fila}: códigos con formato inesperado ({$codigoDepartamento}, {$codigoMunicipio}).");
            }
            if (! str_starts_with($codigoMunicipio, $codigoDepartamento)) {
                throw new RuntimeException("Fila {$fila}: el municipio {$codigoMunicipio} no pertenece al departamento {$codigoDepartamento}.");
            }
            if ($valor('nombre departamento') === '' || $valor('nombre municipio') === '') {
                throw new RuntimeException("Fila {$fila}: nombre vacío.");
            }

            $departamentos[$codigoDepartamento] = ['codigo' => $codigoDepartamento, 'nombre' => $valor('nombre departamento')];
            $municipios[$codigoMunicipio] = [
                'codigo' => $codigoMunicipio,
                'nombre' => $valor('nombre municipio'),
                'departamento' => $codigoDepartamento,
            ];
        }

        ksort($departamentos, SORT_STRING);
        ksort($municipios, SORT_STRING);

        return [
            'departamentos.csv' => array_values($departamentos),
            'municipios.csv' => array_values($municipios),
        ];
    }
}
