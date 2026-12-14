<?php

namespace Database\Seeders;

use App\Models\TextoLegal;
use App\Support\Consentimientos\LectorTextosLegales;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Publica los textos legales de resources/textos-legales en la tabla textos_legales (HC-F1-06). Idempotente:
 * una versión ya publicada se deja como está, pero si su archivo cambió se detiene con un error, porque una
 * versión publicada no cambia (lo ya firmado debe conservar el texto exacto). Corre en todos los entornos.
 */
class TextosLegalesSeeder extends Seeder
{
    public function run(): void
    {
        $versiones = LectorTextosLegales::leer((string) config('consentimientos.carpeta_textos'));

        DB::transaction(function () use ($versiones) {
            foreach ($versiones as $version) {
                $publicada = TextoLegal::query()
                    ->where('tipo', $version['tipo']->value)
                    ->where('version', $version['version'])
                    ->first();

                if ($publicada === null) {
                    TextoLegal::create($version + ['publicado_en' => now()]);

                    continue;
                }

                if ($publicada->sha256 !== $version['sha256']
                    || $publicada->titulo !== $version['titulo']
                    || $publicada->es_borrador !== $version['es_borrador']) {
                    throw new RuntimeException(
                        "El archivo {$version['tipo']->value}/v{$version['version']}.md cambió después de publicado. "
                        .'Una versión publicada no se edita: deje el archivo como estaba y cree la versión siguiente.'
                    );
                }
            }
        });
    }
}
