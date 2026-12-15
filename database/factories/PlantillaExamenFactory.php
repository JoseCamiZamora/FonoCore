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

    /** Plantilla con los componentes de audiometría (HC-F3-03): audiómetro, umbrales, resultados, base y sugerencias. */
    public function conAudiometria(): static
    {
        return $this->state(fn (array $datos) => [
            'definicion' => self::definicionAudiometria($datos['version'] ?? 1),
            'sha256' => hash('sha256', (string) json_encode(self::definicionAudiometria($datos['version'] ?? 1))),
        ]);
    }

    /** @return array<string, mixed> */
    public static function definicionAudiometria(int $version = 1): array
    {
        $opciones = fn (string ...$valores) => array_map(fn ($v) => ['valor' => $v, 'texto' => ucfirst(str_replace('_', ' ', $v))], $valores);
        $clasificacion = $opciones('normal', 'normal_zona_lenguaje_con_descensos', 'funcional_zona_lenguaje_con_descensos', 'hipoacusia');

        return [
            'clave' => 'tamiz', 'version' => $version, 'borrador' => false,
            'listas' => ['si_no' => $opciones('si', 'no')],
            'secciones' => [
                ['clave' => 'examen', 'titulo' => 'Examen', 'bloques' => [
                    ['titulo' => 'Equipo', 'widget' => 'equipo', 'campos' => [
                        ['clave' => 'reposo', 'tipo' => 'numero', 'etiqueta' => 'Reposo', 'min' => 0, 'max' => 48, 'obligatorio' => true],
                    ]],
                ]],
                ['clave' => 'umbrales', 'titulo' => 'Umbrales', 'bloques' => [
                    ['titulo' => 'Umbrales', 'widget' => 'umbrales'],
                    ['titulo' => 'Resultados', 'widget' => 'resultados_audiometria'],
                    ['titulo' => 'Base', 'widget' => 'comparacion_base', 'campos' => [
                        ['clave' => 'nueva_base', 'tipo' => 'opcion', 'etiqueta' => 'Usar como base', 'opciones' => 'si_no', 'sugerencia' => 'nueva_base', 'obligatorio' => true],
                    ]],
                ]],
                ['clave' => 'clasificacion', 'titulo' => 'Clasificación', 'bloques' => [['titulo' => 'Clasificación', 'campos' => [
                    ['clave' => 'oido_derecho', 'tipo' => 'opcion', 'etiqueta' => 'Oído derecho', 'opciones' => $clasificacion, 'sugerencia' => 'clasificacion_derecho', 'obligatorio' => true],
                    ['clave' => 'oido_izquierdo', 'tipo' => 'opcion', 'etiqueta' => 'Oído izquierdo', 'opciones' => $clasificacion, 'sugerencia' => 'clasificacion_izquierdo', 'obligatorio' => true],
                    ['clave' => 'interpretacion', 'tipo' => 'opcion', 'etiqueta' => 'Interpretación', 'opciones' => $opciones('normal_bilateral', 'descenso_unilateral', 'descenso_bilateral'), 'sugerencia' => 'interpretacion', 'obligatorio' => true],
                    ['clave' => 'comparacion', 'tipo' => 'opcion', 'etiqueta' => 'Comparación', 'opciones' => $opciones('sin_cambios', 'cuat', 'cuap', 'no_se_compara'), 'sugerencia' => 'comparacion_base', 'obligatorio' => true],
                ]]]],
            ],
        ];
    }

    /** Plantilla con diagnósticos y recomendaciones (HC-F3-04). */
    public function conDiagnostico(): static
    {
        return $this->state(fn (array $datos) => [
            'definicion' => self::definicionDiagnostico($datos['version'] ?? 1),
            'sha256' => hash('sha256', (string) json_encode(self::definicionDiagnostico($datos['version'] ?? 1))),
        ]);
    }

    /** @return array<string, mixed> */
    public static function definicionDiagnostico(int $version = 1): array
    {
        return [
            'clave' => 'tamiz', 'version' => $version, 'borrador' => false,
            'secciones' => [
                ['clave' => 'diagnostico', 'titulo' => 'Diagnóstico', 'bloques' => [['titulo' => 'Diagnóstico', 'widget' => 'diagnostico']]],
                ['clave' => 'recomendaciones', 'titulo' => 'Recomendaciones', 'bloques' => [['titulo' => 'Recomendaciones', 'widget' => 'recomendaciones', 'campos' => [
                    ['clave' => 'otras', 'tipo' => 'texto_largo', 'etiqueta' => 'Otras recomendaciones'],
                ]]]],
            ],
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
