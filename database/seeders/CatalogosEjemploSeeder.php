<?php

namespace Database\Seeders;

use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\CatalogoOficial;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cuoc;
use App\Models\Catalogos\Eps;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * SOLO DESARROLLO Y PRUEBAS. Unos pocos registros para pruebas rápidas, sin cargar los catálogos completos.
 * - CIE-10 y CUOC: códigos reales, relevantes para fonoaudiología ocupacional. En local los catálogos
 *   oficiales (CatalogosOficialesSeeder) ya traen estos códigos, así que aquí no se tocan.
 * - EPS, ARL y AFP: entidades FICTICIAS (código con prefijo X), para no inventar datos de entidades reales,
 *   hasta tener una fuente oficial de esos catálogos.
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

        $this->sembrar(Cuoc::class, [
            ['codigo' => '22660', 'nombre' => 'Fonoaudiólogos y terapeutas del lenguaje / Fonoaudiólogas y terapeutas del lenguaje'],
            ['codigo' => '42220', 'nombre' => 'Empleados de centros de llamadas / Empleadas de centros de llamadas'],
            ['codigo' => '71120', 'nombre' => 'Albañiles y oficiales de construcción'],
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
