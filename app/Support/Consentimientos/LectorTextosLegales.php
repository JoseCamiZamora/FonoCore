<?php

namespace App\Support\Consentimientos;

use App\Enums\TipoTextoLegal;
use RuntimeException;

/**
 * Lee las versiones de los textos legales desde resources/textos-legales/{tipo}/v{n}.md (HC-F1-06).
 *
 * Cada archivo empieza con un encabezado entre líneas "---" con "titulo" y "borrador" (true/false), y luego
 * el texto. El SHA-256 se calcula sobre el texto ya normalizado (saltos de línea \n, sin espacios al final).
 */
final class LectorTextosLegales
{
    /**
     * @return list<array{tipo: TipoTextoLegal, version: int, titulo: string, contenido: string, sha256: string, es_borrador: bool}>
     */
    public static function leer(string $carpeta): array
    {
        $versiones = [];

        foreach (TipoTextoLegal::cases() as $tipo) {
            foreach (glob($carpeta.DIRECTORY_SEPARATOR.$tipo->value.DIRECTORY_SEPARATOR.'v*.md') ?: [] as $archivo) {
                if (preg_match('/^v([1-9][0-9]*)\.md$/', basename($archivo), $numero) !== 1) {
                    throw new RuntimeException("Nombre de archivo no válido: {$archivo}. Use v1.md, v2.md...");
                }

                $versiones[] = ['tipo' => $tipo, 'version' => (int) $numero[1]] + self::leerArchivo($archivo);
            }
        }

        usort($versiones, fn (array $a, array $b) => [$a['tipo']->value, $a['version']] <=> [$b['tipo']->value, $b['version']]);

        return $versiones;
    }

    /**
     * @return array{titulo: string, contenido: string, sha256: string, es_borrador: bool}
     */
    public static function leerArchivo(string $archivo): array
    {
        $texto = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents($archivo));

        if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $texto, $partes) !== 1) {
            throw new RuntimeException("Falta el encabezado (titulo y borrador entre líneas ---) en {$archivo}.");
        }

        $encabezado = [];
        foreach (explode("\n", $partes[1]) as $linea) {
            if (preg_match('/^(\w+):\s*(.*)$/u', trim($linea), $campo) === 1) {
                $encabezado[$campo[1]] = trim($campo[2]);
            }
        }

        $titulo = $encabezado['titulo'] ?? '';
        $borrador = $encabezado['borrador'] ?? '';
        $contenido = trim(implode("\n", array_map('rtrim', explode("\n", $partes[2]))));

        if ($titulo === '' || ! in_array($borrador, ['true', 'false'], true) || $contenido === '') {
            throw new RuntimeException("El archivo {$archivo} necesita titulo, borrador (true o false) y texto.");
        }

        return [
            'titulo' => $titulo,
            'contenido' => $contenido,
            'sha256' => hash('sha256', $contenido),
            'es_borrador' => $borrador === 'true',
        ];
    }
}
