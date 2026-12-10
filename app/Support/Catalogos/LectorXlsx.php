<?php

namespace App\Support\Catalogos;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lectura mínima de archivos .xlsx (zip + XML de Office Open XML), sin dependencias.
 * Solo lo que necesitan los convertidores de catálogos: la primera hoja y la caché de una tabla dinámica.
 */
final class LectorXlsx
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * Contenido de una entrada del zip (por ejemplo "xl/worksheets/sheet1.xml").
     */
    public static function entrada(string $rutaZip, string $entrada): string
    {
        $zip = new ZipArchive;
        if ($zip->open($rutaZip, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("No se pudo abrir el archivo comprimido: {$rutaZip}");
        }

        $contenido = $zip->getFromName($entrada);
        $zip->close();

        if ($contenido === false) {
            throw new RuntimeException("El archivo no contiene \"{$entrada}\": {$rutaZip}");
        }

        return $contenido;
    }

    public static function existeEntrada(string $rutaZip, string $entrada): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($rutaZip, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $existe = $zip->locateName($entrada) !== false;
        $zip->close();

        return $existe;
    }

    /**
     * Filas de una hoja como listas de texto, con las cadenas compartidas ya resueltas.
     *
     * @return list<list<string>>
     */
    public static function filasDeHoja(string $xmlHoja, ?string $xmlCadenas): array
    {
        $cadenas = [];
        if ($xmlCadenas !== null) {
            foreach (self::xml($xmlCadenas)->children(self::NS)->si as $si) {
                $si->registerXPathNamespace('m', self::NS);
                $cadenas[] = implode('', array_map('strval', $si->xpath('.//m:t') ?: []));
            }
        }

        $filas = [];
        foreach (self::xml($xmlHoja)->children(self::NS)->sheetData->row as $fila) {
            $celdas = [];
            foreach ($fila->c as $celda) {
                $tipo = self::atributo($celda, 't');
                $valor = match ($tipo) {
                    's' => $cadenas[(int) $celda->v] ?? '',
                    'inlineStr' => (string) $celda->is->t,
                    default => (string) $celda->v,
                };
                $celdas[self::columna(self::atributo($celda, 'r'))] = $valor;
            }

            if ($celdas === []) {
                continue;
            }

            $completa = array_fill(0, max(array_keys($celdas)) + 1, '');
            $filas[] = array_values(array_replace($completa, $celdas));
        }

        return $filas;
    }

    /**
     * Registros de la caché de una tabla dinámica, como arreglos campo => texto.
     *
     * @return list<array<string, string>>
     */
    public static function registrosDeTablaDinamica(string $xmlDefinicion, string $xmlRegistros): array
    {
        $campos = [];
        $compartidos = [];
        foreach (self::xml($xmlDefinicion)->children(self::NS)->cacheFields->cacheField as $campo) {
            $campos[] = self::atributo($campo, 'name');
            $valores = [];
            foreach ($campo->sharedItems->children(self::NS) as $item) {
                $valores[] = self::atributo($item, 'v');
            }
            $compartidos[] = $valores;
        }

        $registros = [];
        foreach (self::xml($xmlRegistros)->children(self::NS)->r as $registro) {
            $fila = [];
            $i = 0;
            foreach ($registro->children(self::NS) as $valor) {
                $fila[$campos[$i]] = $valor->getName() === 'x'
                    ? ($compartidos[$i][(int) self::atributo($valor, 'v')] ?? '')
                    : self::atributo($valor, 'v');
                $i++;
            }
            $registros[] = $fila;
        }

        return $registros;
    }

    /**
     * Atributo sin prefijo. Al recorrer elementos con children(NS), SimpleXML no los encuentra
     * con $elemento['nombre'] si el archivo usa prefijo (por ejemplo "x:c" en el Excel de SISPRO).
     */
    private static function atributo(SimpleXMLElement $elemento, string $nombre): string
    {
        return (string) ($elemento->attributes()[$nombre] ?? '');
    }

    private static function xml(string $contenido): SimpleXMLElement
    {
        $previo = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($contenido, options: LIBXML_NONET);
        libxml_use_internal_errors($previo);

        if ($xml === false) {
            throw new RuntimeException('El XML del archivo de Excel no es válido.');
        }

        return $xml;
    }

    /** "C12" => 2 (columna base 0). */
    private static function columna(string $referencia): int
    {
        $letras = preg_replace('/[^A-Z]/', '', $referencia) ?? '';
        $numero = 0;
        foreach (str_split($letras) as $letra) {
            $numero = $numero * 26 + (ord($letra) - 64);
        }

        return max($numero - 1, 0);
    }
}
