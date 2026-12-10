<?php

namespace App\Support\Catalogos\Convertidores;

use RuntimeException;
use Smalot\PdfParser\Parser;

/**
 * Listado del Ministerio de Salud "EPS VIGENTES DEL RÉGIMEN CONTRIBUTIVO Y SUBSIDIADO – SGSSS"
 * (Subdirección de la Operación del Aseguramiento en Salud), a partir del texto del PDF.
 *
 * Cada fila trae: número, entidad, código (uno, o dos separados por " - " si opera en ambos regímenes),
 * código de movilidad (o N/A), NIT de 9 dígitos y régimen. Una fila por entidad (decisión del
 * 10 de diciembre de 2026): el primer código es el principal y el resto queda como referencia.
 *
 * Lee el PDF con smalot/pdfparser, que es dependencia solo de desarrollo: este comando se corre en
 * desarrollo y los entornos solo cargan el CSV resultante.
 */
final class ConvertidorEpsMinsalud implements Convertidor
{
    private const CODIGO = '[A-Z]{3,5}\d{1,3}';

    private const REGIMENES = [
        'AMBOS REGÍMENES' => 'ambos',
        'CONTRIBUTIVO' => 'contributivo',
        'SUBSIDIADO' => 'subsidiado',
    ];

    public function convertir(string $rutaOrigen): array
    {
        if (! class_exists(Parser::class)) {
            throw new RuntimeException('Falta smalot/pdfparser (composer install con dependencias de desarrollo).');
        }

        return ['eps.csv' => $this->desdeTexto((new Parser)->parseFile($rutaOrigen)->getText())];
    }

    /**
     * @return list<array<string, string>>
     */
    public function desdeTexto(string $texto): array
    {
        $plano = trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
        $inicio = mb_strpos($plano, 'RÉGIMEN ');
        if ($inicio === false) {
            throw new RuntimeException('El texto no tiene el encabezado del listado de EPS del Ministerio de Salud.');
        }

        $codigos = self::CODIGO.'(?:\s*-\s*'.self::CODIGO.')?';
        $patron = '/(\d{1,2})\s+(.+?)\s+('.$codigos.')\s+('.$codigos.'|N\/A)\s+(\d{9})\s+(AMBOS REGÍMENES|CONTRIBUTIVO|SUBSIDIADO)/u';

        preg_match_all($patron, mb_substr($plano, $inicio + mb_strlen('RÉGIMEN ')), $coincidencias, PREG_SET_ORDER);

        $filas = [];
        foreach ($coincidencias as $esperado => $c) {
            $numero = $esperado + 1;
            if ((int) $c[1] !== $numero) {
                throw new RuntimeException("Se esperaba la fila {$numero} del listado y se leyó la {$c[1]}: alguna fila no se pudo leer, revise el PDF.");
            }

            $principales = $this->codigos($c[3]);
            $filas[] = [
                'codigo' => array_shift($principales),
                'nombre' => trim($c[2]),
                'nit' => $c[5],
                'regimen' => self::REGIMENES[$c[6]],
                'codigos_alternos' => implode(', ', $principales),
                'codigos_movilidad' => $c[4] === 'N/A' ? '' : implode(', ', $this->codigos($c[4])),
            ];
        }

        if ($filas === []) {
            throw new RuntimeException('No se encontró ninguna EPS en el listado.');
        }

        return $filas;
    }

    /** @return list<string> */
    private function codigos(string $texto): array
    {
        return array_values(array_filter(array_map('trim', explode('-', $texto))));
    }
}
