<?php

namespace App\Actions\Examenes;

use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\PlantillaInvalida;
use App\Models\Catalogos\TipoExamen;
use App\Models\PlantillaExamen;
use Illuminate\Support\Facades\DB;

/**
 * Publica en plantillas_examen las plantillas del repositorio (HC-F3-01; plan §3.4): plantillas/{examen}/v{n}.json,
 * donde {examen} es el código de tipos_examen. Idempotente: lo ya publicado se deja como está, pero si un archivo
 * publicado cambió se detiene sin publicar nada, porque las historias diligenciadas dependen de esa versión.
 */
class PublicarPlantillas
{
    /**
     * @return list<string> Las versiones que se publicaron ("tamiz v1").
     *
     * @throws PlantillaInvalida
     */
    public function __invoke(?string $carpeta = null): array
    {
        $archivos = glob(($carpeta ?? (string) config('clinico.carpeta_plantillas')).'/*/*.json') ?: [];
        natsort($archivos);

        return DB::transaction(fn () => array_values(array_filter(array_map($this->publicar(...), $archivos))));
    }

    private function publicar(string $archivo): ?string
    {
        $codigo = basename(dirname($archivo));
        $nombre = "{$codigo}/".basename($archivo);
        $json = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents($archivo));
        $datos = json_decode($json, true);

        if (! is_array($datos)) {
            throw new PlantillaInvalida("{$nombre} no es un JSON válido: ".json_last_error_msg().'.');
        }

        try {
            $plantilla = Plantilla::desde($datos);
        } catch (PlantillaInvalida $e) {
            throw new PlantillaInvalida("{$nombre}: {$e->getMessage()}", previous: $e);
        }

        if ($plantilla->clave !== $codigo || basename($archivo) !== "v{$plantilla->version}.json") {
            throw new PlantillaInvalida("{$nombre}: la clave y la version del archivo no coinciden con su carpeta y su nombre.");
        }

        $tipo = TipoExamen::where('codigo', $codigo)->first()
            ?? throw new PlantillaInvalida("{$nombre}: no existe el tipo de examen \"{$codigo}\".");
        $sha256 = hash('sha256', $json);
        $publicada = PlantillaExamen::where('tipo_examen_id', $tipo->id)->where('version', $plantilla->version)->first();

        if ($publicada !== null) {
            if ($publicada->sha256 !== $sha256) {
                throw new PlantillaInvalida("{$nombre} cambió después de publicado. Deje el archivo como estaba y cree la versión siguiente.");
            }

            return null;
        }

        PlantillaExamen::create([
            'tipo_examen_id' => $tipo->id,
            'version' => $plantilla->version,
            'definicion' => $datos,
            'sha256' => $sha256,
            'es_borrador' => $plantilla->esBorrador,
            'publicado_en' => now(),
        ]);

        return "{$codigo} v{$plantilla->version}".($plantilla->esBorrador ? ' (borrador)' : '');
    }
}
