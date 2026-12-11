<?php

namespace App\Support\Catalogos\Convertidores;

use App\Support\Catalogos\LectorXlsx;
use RuntimeException;

/**
 * CUOC del DANE: "CUOC-Estructura-<año>.xlsx".
 *
 * El DANE publica la estructura como tabla dinámica: los datos no están en las celdas sino en su caché.
 * Cada registro trae los cinco niveles y una denominación, por ejemplo
 * OC = "01100 Oficiales de las Fuerzas Militares", DEN = "01100.002 Almirante de la Armada Nacional".
 * Produce dos CSV: las ocupaciones (OC) y sus denominaciones (DEN), enlazadas por el código de la ocupación.
 */
final class ConvertidorCuoc implements Convertidor
{
    public function convertir(string $rutaOrigen): array
    {
        $definicion = 'xl/pivotCache/pivotCacheDefinition1.xml';
        $registros = 'xl/pivotCache/pivotCacheRecords1.xml';

        if (! LectorXlsx::existeEntrada($rutaOrigen, $registros)) {
            throw new RuntimeException('El Excel de la CUOC no trae la tabla dinámica esperada; revise si el DANE cambió el formato.');
        }

        return $this->desdeTablaDinamica(
            LectorXlsx::entrada($rutaOrigen, $definicion),
            LectorXlsx::entrada($rutaOrigen, $registros),
        );
    }

    /**
     * @return array{'cuoc.csv': list<array<string, string>>, 'cuoc-denominaciones.csv': list<array<string, string>>}
     */
    public function desdeTablaDinamica(string $xmlDefinicion, string $xmlRegistros): array
    {
        $ocupaciones = [];
        $denominaciones = [];

        foreach (LectorXlsx::registrosDeTablaDinamica($xmlDefinicion, $xmlRegistros) as $numero => $registro) {
            if (! isset($registro['OC'], $registro['DEN'])) {
                throw new RuntimeException('La tabla dinámica de la CUOC no tiene los campos OC y DEN.');
            }

            [$codigoOcupacion, $nombreOcupacion] = $this->separar($registro['OC'], '/^\d{5}$/', $numero);
            [$codigoDenominacion, $nombreDenominacion] = $this->separar($registro['DEN'], '/^\d{5}\.\d{3}$/', $numero);

            if (! str_starts_with($codigoDenominacion, $codigoOcupacion.'.')) {
                throw new RuntimeException("Registro {$numero}: la denominación {$codigoDenominacion} no pertenece a la ocupación {$codigoOcupacion}.");
            }

            $ocupaciones[$codigoOcupacion] = ['codigo' => $codigoOcupacion, 'nombre' => $nombreOcupacion];
            $denominaciones[$codigoDenominacion] = [
                'codigo' => $codigoDenominacion,
                'nombre' => $nombreDenominacion,
                'ocupacion' => $codigoOcupacion,
            ];
        }

        ksort($ocupaciones, SORT_STRING);
        ksort($denominaciones, SORT_STRING);

        return [
            'cuoc.csv' => array_values($ocupaciones),
            'cuoc-denominaciones.csv' => array_values($denominaciones),
        ];
    }

    /**
     * "01100 Oficiales de las Fuerzas Militares" => ["01100", "Oficiales de las Fuerzas Militares"].
     *
     * @return array{0: string, 1: string}
     */
    private function separar(string $texto, string $patronCodigo, int $numero): array
    {
        $partes = preg_split('/\s+/u', trim($texto), 2) ?: [];
        $codigo = $partes[0] ?? '';
        $nombre = trim($partes[1] ?? '');

        if (! preg_match($patronCodigo, $codigo) || $nombre === '') {
            throw new RuntimeException("Registro {$numero}: no se reconoce el código en \"{$texto}\".");
        }

        return [$codigo, $nombre];
    }
}
