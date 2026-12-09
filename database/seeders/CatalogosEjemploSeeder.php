<?php

namespace Database\Seeders;

use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\CatalogoOficial;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Ciuo08;
use App\Models\Catalogos\Eps;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * SOLO DESARROLLO Y PRUEBAS. Unos pocos registros para trabajar mientras se cargan
 * los catálogos oficiales con "php artisan catalogos:importar".
 * - CIE-10 y CIUO-08: códigos reales, relevantes para fonoaudiología ocupacional.
 * - EPS, ARL y AFP: entidades FICTICIAS (código con prefijo X), para no inventar datos de entidades reales.
 * Todos quedan con fuente = "ejemplo-desarrollo"; una importación oficial con --desactivar-ausentes los inactiva.
 */
class CatalogosEjemploSeeder extends Seeder
{
    public const FUENTE = 'ejemplo-desarrollo';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('CatalogosEjemploSeeder no se ejecuta en producción.');
        }

        $this->sembrar(Cie10::class, [
            ['codigo' => 'H833', 'nombre' => 'Efectos del ruido sobre el oído interno'],
            ['codigo' => 'H903', 'nombre' => 'Hipoacusia neurosensorial, bilateral'],
            ['codigo' => 'H931', 'nombre' => 'Tinnitus'],
            ['codigo' => 'R490', 'nombre' => 'Disfonía'],
            ['codigo' => 'J380', 'nombre' => 'Parálisis de las cuerdas vocales y de la laringe'],
        ]);

        $this->sembrar(Ciuo08::class, [
            ['codigo' => '2266', 'nombre' => 'Audiólogos y logopedas'],
            ['codigo' => '4222', 'nombre' => 'Empleados de centros de llamadas'],
            ['codigo' => '7112', 'nombre' => 'Albañiles'],
            ['codigo' => '8160', 'nombre' => 'Operadores de máquinas para elaborar alimentos y productos afines'],
        ]);

        foreach ([Eps::class => 'EPS', Arl::class => 'ARL', Afp::class => 'AFP'] as $modelo => $sigla) {
            $this->sembrar($modelo, [
                ['codigo' => "X{$sigla}01", 'nombre' => "{$sigla} de ejemplo uno"],
                ['codigo' => "X{$sigla}02", 'nombre' => "{$sigla} de ejemplo dos"],
            ]);
        }
    }

    /**
     * @param  class-string<CatalogoOficial>  $modelo
     * @param  list<array{codigo: string, nombre: string}>  $filas
     */
    private function sembrar(string $modelo, array $filas): void
    {
        foreach ($filas as $fila) {
            $registro = $modelo::firstOrNew(['codigo' => $fila['codigo']], ['nombre' => $fila['nombre']]);

            if (! $registro->exists) {
                $registro->forceFill(['fuente' => self::FUENTE, 'version_fuente' => 'n/a'])->save();
            }
        }
    }
}
