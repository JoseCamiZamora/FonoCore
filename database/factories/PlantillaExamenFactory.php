<?php

namespace Database\Factories;

use App\Models\PlantillaExamen;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Plantilla corta para pruebas, con un campo de cada clase. La real se publica con PlantillasSeeder.
 *
 * @extends Factory<PlantillaExamen>
 */
class PlantillaExamenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo_examen_id' => fn () => OrdenFactory::tipoExamen('tamiz')->id,
            'version' => 1,
            'definicion' => fn (array $datos) => self::definicion($datos['version']),
            'sha256' => fn (array $datos) => hash('sha256', (string) json_encode(self::definicion($datos['version']))),
            'es_borrador' => false,
            'publicado_en' => now(),
        ];
    }

    /** @return array<string, mixed> */
    public static function definicion(int $version = 1): array
    {
        $opciones = fn (string ...$valores) => array_map(fn ($v) => ['valor' => $v, 'texto' => ucfirst($v)], $valores);

        return [
            'clave' => 'tamiz', 'version' => $version, 'borrador' => false,
            'listas' => ['estado' => $opciones('normal', 'anormal')],
            'secciones' => [
                ['clave' => 'primera', 'titulo' => 'Primera', 'bloques' => [['titulo' => 'Bloque', 'campos' => [
                    ['clave' => 'oido', 'tipo' => 'opcion', 'etiqueta' => 'Oído', 'opciones' => 'estado', 'obligatorio' => true],
                    ['clave' => 'oido_cual', 'tipo' => 'texto', 'etiqueta' => 'Detalle', 'max' => 20, 'obligatorio' => true, 'si' => ['campo' => 'oido', 'valor' => 'anormal']],
                    ['clave' => 'riesgos', 'tipo' => 'casillas', 'etiqueta' => 'Riesgos', 'opciones' => $opciones('ruido', 'vibracion')],
                ]]]],
                ['clave' => 'segunda', 'titulo' => 'Segunda', 'bloques' => [['titulo' => null, 'campos' => [
                    ['clave' => 'horas', 'tipo' => 'numero', 'etiqueta' => 'Horas', 'min' => 0, 'max' => 24, 'obligatorio' => true],
                    ['clave' => 'ultima', 'tipo' => 'fecha', 'etiqueta' => 'Última'],
                    ['clave' => 'trabajos', 'tipo' => 'filas', 'etiqueta' => 'Trabajo', 'max' => 2, 'columnas' => [
                        ['clave' => 'empresa', 'tipo' => 'texto', 'etiqueta' => 'Empresa', 'obligatorio' => true],
                        ['clave' => 'estado', 'tipo' => 'opcion', 'etiqueta' => 'Estado', 'opciones' => 'estado'],
                    ]],
                ]]]],
            ],
        ];
    }
}
