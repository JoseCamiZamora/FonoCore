<?php

namespace App\Support\Catalogos\Convertidores;

use App\Support\Catalogos\LectorXlsx;
use RuntimeException;

/**
 * CIE-11 de la OMS: "SimpleTabulation-ICD-11-MMS-es.zip" (o el .txt que trae dentro), separado por tabuladores.
 *
 * Toma solo las categorías (entidades con código) de los capítulos 01 a 25, que son los diagnósticos.
 * Se excluyen el capítulo V (funcionamiento), el 26 (medicina tradicional) y el X (códigos de extensión,
 * que solo complementan a un código principal).
 *
 * El título se guarda tal como lo publica la OMS; solo se quitan los guiones iniciales ("- - ")
 * con que el archivo marca la profundidad en la jerarquía. Si la OMS aún no tradujo una categoría
 * (en 2026-01: QA47.6 y QA47.7), se usa su título oficial en inglés y queda en sinTraduccion().
 */
final class ConvertidorCie11 implements Convertidor
{
    public const ARCHIVO_TSV = 'SimpleTabulation-ICD-11-MMS-es.txt';

    private const ULTIMO_CAPITULO_DIAGNOSTICO = 25;

    /** @var list<string> */
    private array $sinTraduccion = [];

    /**
     * Códigos que quedaron con el título en inglés porque la OMS no publica traducción.
     *
     * @return list<string>
     */
    public function sinTraduccion(): array
    {
        return $this->sinTraduccion;
    }

    public function convertir(string $rutaOrigen): array
    {
        $contenido = str_ends_with(strtolower($rutaOrigen), '.zip')
            ? LectorXlsx::entrada($rutaOrigen, self::ARCHIVO_TSV)
            : (string) file_get_contents($rutaOrigen);

        return ['cie11.csv' => $this->desdeTsv($contenido)];
    }

    /**
     * @return list<array<string, string>>
     */
    public function desdeTsv(string $contenido): array
    {
        $lineas = preg_split('/\r\n|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? '') ?: [];
        $encabezado = str_getcsv((string) array_shift($lineas), "\t", '"', '');
        $posicion = array_flip($encabezado);

        $this->sinTraduccion = [];

        foreach (['Linearization URI', 'Code', 'Title', 'TitleEN', 'ClassKind', 'IsResidual', 'ChapterNo', 'isLeaf'] as $columna) {
            if (! isset($posicion[$columna])) {
                throw new RuntimeException("El archivo de la CIE-11 no tiene la columna \"{$columna}\".");
            }
        }

        $filas = [];
        foreach ($lineas as $linea) {
            if (trim($linea) === '') {
                continue;
            }

            $celdas = str_getcsv($linea, "\t", '"', '');
            $valor = fn (string $columna): string => trim((string) ($celdas[$posicion[$columna]] ?? ''));
            $capitulo = $valor('ChapterNo');

            if ($valor('ClassKind') !== 'category' || $valor('Code') === '') {
                continue;
            }
            if (! ctype_digit($capitulo) || (int) $capitulo > self::ULTIMO_CAPITULO_DIAGNOSTICO) {
                continue;
            }

            $nombre = $this->sinGuiones($valor('Title'));
            if ($nombre === '') {
                $nombre = $this->sinGuiones($valor('TitleEN'));
                $this->sinTraduccion[] = $valor('Code');
            }

            $filas[] = [
                'codigo' => $valor('Code'),
                'nombre' => $nombre,
                'uri' => $valor('Linearization URI'),
                'capitulo' => str_pad($capitulo, 2, '0', STR_PAD_LEFT),
                'es_hoja' => $this->booleano($valor('isLeaf')),
                'es_residual' => $this->booleano($valor('IsResidual')),
            ];
        }

        return $filas;
    }

    private function sinGuiones(string $titulo): string
    {
        return trim(preg_replace('/^(?:-\s*)+/u', '', $titulo) ?? $titulo);
    }

    private function booleano(string $valor): string
    {
        return strcasecmp($valor, 'true') === 0 ? 'true' : 'false';
    }
}
