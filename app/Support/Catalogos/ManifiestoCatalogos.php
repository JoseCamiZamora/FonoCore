<?php

namespace App\Support\Catalogos;

use App\Enums\CatalogoImportable;
use RuntimeException;

/**
 * manifiesto.json de database/seeders/catalogos/: qué CSV oficiales hay, de qué fuente y versión,
 * de qué archivo original salieron (con su SHA-256) y cuántos registros traen.
 *
 * @phpstan-type Entrada array{
 *     catalogo: string,
 *     archivo: string,
 *     registros: int,
 *     sha256: string|false,
 *     fuente: string,
 *     version_fuente: string,
 *     url: string|null,
 *     licencia: string|null,
 *     origen: array{archivo: string, sha256: string|false},
 *     convertido_en: string
 * }
 */
final class ManifiestoCatalogos
{
    public const ARCHIVO = 'manifiesto.json';

    /** @var array<string, Entrada> catálogo => entrada */
    private array $entradas = [];

    public function __construct(private readonly string $directorio)
    {
        $ruta = $this->ruta();
        if (! is_file($ruta)) {
            return;
        }

        $datos = json_decode((string) file_get_contents($ruta), true);
        if (! is_array($datos) || ! is_array($datos['catalogos'] ?? null)) {
            throw new RuntimeException("El manifiesto de catálogos no es válido: {$ruta}");
        }

        /** @var Entrada $entrada */
        foreach ($datos['catalogos'] as $entrada) {
            $this->entradas[$entrada['catalogo']] = $entrada;
        }
    }

    public static function directorio(): string
    {
        return database_path('seeders/catalogos');
    }

    /** @param  Entrada  $entrada */
    public function registrar(array $entrada): void
    {
        $this->entradas[$entrada['catalogo']] = $entrada;
    }

    /**
     * Entradas en orden de carga: cada catálogo después del que requiere (CUOC antes que sus denominaciones).
     *
     * @return list<Entrada>
     */
    public function entradas(): array
    {
        $orden = array_flip(CatalogoImportable::valores());
        $entradas = array_values($this->entradas);
        usort($entradas, fn (array $a, array $b) => ($orden[$a['catalogo']] ?? PHP_INT_MAX) <=> ($orden[$b['catalogo']] ?? PHP_INT_MAX));

        return $entradas;
    }

    public function rutaCsv(string $archivo): string
    {
        return $this->directorio.DIRECTORY_SEPARATOR.$archivo;
    }

    public function guardar(): void
    {
        $contenido = json_encode(
            ['catalogos' => $this->entradas()],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        file_put_contents($this->ruta(), $contenido."\n");
    }

    private function ruta(): string
    {
        return $this->directorio.DIRECTORY_SEPARATOR.self::ARCHIVO;
    }
}
