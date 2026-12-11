<?php

namespace App\Console\Commands;

use App\Enums\CatalogoImportable;
use App\Support\Catalogos\Convertidores\ConvertidorCie11;
use App\Support\Catalogos\Convertidores\ConvertidorCuoc;
use App\Support\Catalogos\Convertidores\ConvertidorDivipola;
use App\Support\Catalogos\Convertidores\ConvertidorEpsMinsalud;
use App\Support\Catalogos\Convertidores\ConvertidorTablaSispro;
use App\Support\Catalogos\ManifiestoCatalogos;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Convierte el archivo publicado por la fuente oficial en los CSV de database/seeders/catalogos/
 * y registra su procedencia en manifiesto.json. Luego "php artisan db:seed" los carga en cada entorno.
 *
 * Para actualizar un catálogo (nueva versión de la CIE-11, de la CUOC o de SISPRO) basta con volver a
 * correr este comando con el archivo nuevo y hacer commit de los CSV y del manifiesto.
 */
class ConvertirCatalogo extends Command
{
    protected $signature = 'catalogos:convertir
        {fuente-oficial : cie10, arl, afp, tipos-documento, paises, sexos o grupos-etnicos (Excel de SISPRO), eps (PDF del Ministerio de Salud), cie11 (zip de la OMS), cuoc (Excel del DANE) o divipola (CSV del DANE en datos.gov.co)}
        {archivo : Ruta del archivo tal como lo publica la fuente}
        {--fuente= : Entidad y documento de origen, p. ej. "OMS - CIE-11 MMS en español"}
        {--version-fuente= : Versión o fecha de publicación, p. ej. "2026-01"}
        {--url= : Dónde se descargó}
        {--licencia= : Licencia o condiciones de uso de la fuente}
        {--destino= : Carpeta de salida (por defecto database/seeders/catalogos)}';

    protected $description = 'Convierte un archivo oficial (tablas de SISPRO, EPS del Ministerio de Salud, CIE-11 de la OMS, CUOC y DIVIPOLA del DANE) en los CSV del seeder';

    public function handle(): int
    {
        $convertidor = match ((string) $this->argument('fuente-oficial')) {
            'cie10' => ConvertidorTablaSispro::cie10(),
            'arl' => ConvertidorTablaSispro::arl(),
            'afp' => ConvertidorTablaSispro::afp(),
            'tipos-documento' => ConvertidorTablaSispro::tiposDocumento(),
            'paises' => ConvertidorTablaSispro::paises(),
            'sexos' => ConvertidorTablaSispro::sexos(),
            'grupos-etnicos' => ConvertidorTablaSispro::gruposEtnicos(),
            'eps' => new ConvertidorEpsMinsalud,
            'cie11' => new ConvertidorCie11,
            'cuoc' => new ConvertidorCuoc,
            'divipola' => new ConvertidorDivipola,
            default => null,
        };

        if ($convertidor === null) {
            $this->error('Fuente no válida. Opciones: cie10, cie11, cuoc, eps, arl, afp, tipos-documento, paises, sexos, grupos-etnicos, divipola.');

            return self::FAILURE;
        }

        $fuente = trim((string) $this->option('fuente'));
        $version = trim((string) $this->option('version-fuente'));
        if ($fuente === '' || $version === '') {
            $this->error('Debes indicar --fuente y --version-fuente: son la trazabilidad del catálogo.');

            return self::FAILURE;
        }

        $origen = (string) $this->argument('archivo');
        if (! is_file($origen) || ! is_readable($origen)) {
            $this->error("No se puede leer el archivo: {$origen}");

            return self::FAILURE;
        }

        try {
            $archivos = $convertidor->convertir($origen);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $destino = (string) ($this->option('destino') ?: ManifiestoCatalogos::directorio());
        File::ensureDirectoryExists($destino);
        $manifiesto = new ManifiestoCatalogos($destino);
        $resumen = [];

        foreach ($archivos as $nombreCsv => $filas) {
            if ($filas === []) {
                $this->error("La conversión no produjo filas para {$nombreCsv}. No se escribió nada.");

                return self::FAILURE;
            }

            $catalogo = CatalogoImportable::from(basename($nombreCsv, '.csv'));
            $ruta = $destino.DIRECTORY_SEPARATOR.$nombreCsv;
            $this->escribirCsv($ruta, $filas);

            $manifiesto->registrar([
                'catalogo' => $catalogo->value,
                'archivo' => $nombreCsv,
                'registros' => count($filas),
                'sha256' => hash_file('sha256', $ruta),
                'fuente' => $fuente,
                'version_fuente' => $version,
                'url' => $this->option('url') ?: null,
                'licencia' => $this->option('licencia') ?: null,
                'origen' => ['archivo' => basename($origen), 'sha256' => hash_file('sha256', $origen)],
                'convertido_en' => Carbon::now()->toDateString(),
            ]);

            $resumen[] = [$catalogo->value, $nombreCsv, count($filas)];
        }

        $manifiesto->guardar();

        if ($convertidor instanceof ConvertidorCie11 && $convertidor->sinTraduccion() !== []) {
            $this->warn('Sin traducción al español en la fuente (quedan con su título oficial en inglés): '.implode(', ', $convertidor->sinTraduccion()).'.');
        }

        $this->table(['Catálogo', 'Archivo', 'Registros'], $resumen);
        $this->info('Conversión completada. Revise el resultado y haga commit de los CSV y de manifiesto.json.');

        return self::SUCCESS;
    }

    /**
     * CSV en UTF-8 sin BOM, separado por comas y con saltos de línea \n (estable entre sistemas).
     *
     * @param  list<array<string, string>>  $filas
     */
    private function escribirCsv(string $ruta, array $filas): void
    {
        $manejador = fopen($ruta, 'wb');
        if ($manejador === false) {
            throw new RuntimeException("No se pudo escribir {$ruta}");
        }

        fputcsv($manejador, array_keys($filas[0]), ',', '"', '', "\n");
        foreach ($filas as $fila) {
            fputcsv($manejador, array_values($fila), ',', '"', '', "\n");
        }

        fclose($manejador);
    }
}
