<?php

namespace App\Support\Catalogos\Convertidores;

/**
 * Convierte el archivo publicado por una fuente oficial en los CSV que lee "catalogos:importar".
 * Solo transforma formato: no cambia códigos ni nombres.
 */
interface Convertidor
{
    /**
     * @return array<string, list<array<string, string>>> nombre del CSV => filas (encabezado => valor)
     */
    public function convertir(string $rutaOrigen): array;
}
