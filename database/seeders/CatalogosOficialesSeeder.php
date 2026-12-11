<?php

namespace Database\Seeders;

use App\Enums\CatalogoImportable;
use App\Support\Catalogos\ManifiestoCatalogos;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga los catálogos oficiales de database/seeders/catalogos/ según manifiesto.json.
 * Se ejecuta en todos los entornos con "php artisan db:seed".
 *
 * - Verifica el SHA-256 de cada CSV contra el manifiesto antes de importar.
 * - Si la versión del manifiesto ya está cargada completa, no hace nada (db:seed sigue siendo rápido).
 * - Importa con --desactivar-ausentes: el CSV es la lista oficial completa, así que lo que no viene
 *   (por ejemplo, datos de ejemplo o códigos retirados) queda inactivo, nunca borrado.
 */
class CatalogosOficialesSeeder extends Seeder
{
    /** Carpeta del manifiesto; las pruebas la cambian. */
    public ?string $directorio = null;

    public function run(): void
    {
        $manifiesto = new ManifiestoCatalogos($this->directorio ?? ManifiestoCatalogos::directorio());

        foreach ($manifiesto->entradas() as $entrada) {
            $catalogo = CatalogoImportable::from($entrada['catalogo']);
            $ruta = $manifiesto->rutaCsv($entrada['archivo']);

            if (! is_file($ruta) || hash_file('sha256', $ruta) !== $entrada['sha256']) {
                throw new RuntimeException("El archivo {$entrada['archivo']} no existe o no coincide con su SHA-256 del manifiesto.");
            }

            if ($this->yaCargado($catalogo, $entrada['fuente'], $entrada['version_fuente'], $entrada['registros'])) {
                $this->command->line("  {$catalogo->value}: versión {$entrada['version_fuente']} ya cargada.");

                continue;
            }

            $codigo = Artisan::call('catalogos:importar', [
                'catalogo' => $catalogo->value,
                'archivo' => $ruta,
                '--fuente' => $entrada['fuente'],
                '--version-fuente' => $entrada['version_fuente'],
                '--desactivar-ausentes' => true,
            ]);

            if ($codigo !== 0) {
                throw new RuntimeException("No se pudo importar {$catalogo->value}:\n".Artisan::output());
            }

            $this->command->line("  {$catalogo->value}: {$entrada['registros']} registros de la versión {$entrada['version_fuente']}.");
        }
    }

    private function yaCargado(CatalogoImportable $catalogo, string $fuente, string $version, int $registros): bool
    {
        $tabla = (new ($catalogo->modelo()))->getTable();
        $activos = DB::table($tabla)->where('activo', true)
            ->when($catalogo->tieneOpcionesDelSistema(), fn ($q) => $q->where('es_del_sistema', false));

        return (clone $activos)->count() === $registros
            && $activos->where('fuente', $fuente)->where('version_fuente', $version)->count() === $registros;
    }
}
