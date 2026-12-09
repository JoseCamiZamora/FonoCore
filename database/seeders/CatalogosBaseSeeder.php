<?php

namespace Database\Seeders;

use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\TipoEvaluacion;
use Illuminate\Database\Seeder;

/**
 * Catálogos propios de la operación, seguros en producción.
 * Usa firstOrCreate: crea lo que falta y nunca sobrescribe lo que el Super admin haya editado.
 */
class CatalogosBaseSeeder extends Seeder
{
    /** Tipos de evaluación observados en SIMEON (docs/analisis-referencia-simeon.md). */
    private const TIPOS_EVALUACION = [
        'pre_ingreso' => 'Pre-ingreso',
        'periodico' => 'Periódico',
        'cambio_ocupacion' => 'Cambio de ocupación',
        'egreso' => 'Egreso',
        'post_incapacidad' => 'Post-incapacidad',
        'retorno_laboral' => 'Retorno laboral',
        'seguimiento' => 'Seguimiento',
    ];

    /**
     * Énfasis confirmados. SIMEON tiene 19; los demás se agregan cuando la profesional
     * entregue la lista oficial (decisión del 9 de diciembre de 2026).
     */
    private const ENFASIS = [
        'sistema_fonatorio' => 'Sistema Fonatorio',
    ];

    public function run(): void
    {
        $this->sembrar(TipoEvaluacion::class, self::TIPOS_EVALUACION);
        $this->sembrar(Enfasis::class, self::ENFASIS);
    }

    /**
     * @param  class-string<TipoEvaluacion|Enfasis>  $modelo
     * @param  array<string, string>  $items
     */
    private function sembrar(string $modelo, array $items): void
    {
        $orden = 0;
        foreach ($items as $codigo => $nombre) {
            $modelo::firstOrCreate(['codigo' => $codigo], ['nombre' => $nombre, 'orden' => $orden += 10]);
        }
    }
}
