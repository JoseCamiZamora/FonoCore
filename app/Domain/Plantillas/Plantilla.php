<?php

namespace App\Domain\Plantillas;

/**
 * Plantilla de un examen (plan §3.4): secciones → bloques → campos. PHP puro: se lee del JSON del repositorio o de
 * plantillas_examen.definicion y valida su estructura. Las claves de campo son únicas en toda la plantilla,
 * porque las respuestas se guardan en un solo nivel (clave => valor).
 */
final readonly class Plantilla
{
    /**
     * @param  array<string, array{titulo: string, bloques: list<array{titulo: string|null, campos: list<Campo>}>}>  $secciones
     * @param  array<string, Campo>  $campos
     */
    private function __construct(
        public string $clave,
        public int $version,
        public bool $esBorrador,
        public array $secciones,
        public array $campos,
    ) {}

    /** @param  array<string, mixed>  $datos */
    public static function desde(array $datos): self
    {
        $clave = $datos['clave'] ?? null;
        $version = $datos['version'] ?? null;

        if (! is_string($clave) || $clave === '' || ! is_int($version) || $version < 1 || ! is_bool($datos['borrador'] ?? null)) {
            throw new PlantillaInvalida('La plantilla necesita clave, version (entero desde 1) y borrador (true o false).');
        }

        $listas = [];
        foreach ((array) ($datos['listas'] ?? []) as $nombre => $opciones) {
            $listas[(string) $nombre] = self::lista((string) $nombre, $opciones);
        }

        $secciones = [];
        $campos = [];

        foreach ((array) ($datos['secciones'] ?? []) as $seccion) {
            $claveSeccion = (string) ($seccion['clave'] ?? '');

            if ($claveSeccion === '' || isset($secciones[$claveSeccion]) || ($seccion['titulo'] ?? '') === '' || ($seccion['bloques'] ?? []) === []) {
                throw new PlantillaInvalida("La sección \"{$claveSeccion}\" necesita una clave única, título y bloques.");
            }

            $bloques = [];
            foreach ($seccion['bloques'] as $bloque) {
                $delBloque = [];
                foreach ($bloque['campos'] ?? [] as $definicion) {
                    $campo = Campo::desde($definicion, $listas);

                    if (isset($campos[$campo->clave])) {
                        throw new PlantillaInvalida("El campo {$campo->clave} está repetido.");
                    }

                    $delBloque[] = $campos[$campo->clave] = $campo;
                }

                if ($delBloque === []) {
                    throw new PlantillaInvalida("La sección {$claveSeccion} tiene un bloque sin campos.");
                }

                $bloques[] = ['titulo' => $bloque['titulo'] ?? null, 'campos' => $delBloque];
            }

            $secciones[$claveSeccion] = ['titulo' => (string) $seccion['titulo'], 'bloques' => $bloques];
        }

        if ($secciones === []) {
            throw new PlantillaInvalida('La plantilla no tiene secciones.');
        }

        foreach ($campos as $campo) {
            if ($campo->si !== null && ! array_key_exists($campo->si['valor'], ($campos[$campo->si['campo']] ?? null)->opciones ?? [])) {
                throw new PlantillaInvalida("La condición del campo {$campo->clave} usa un campo o un valor que no existe.");
            }
        }

        return new self($clave, $version, $datos['borrador'], $secciones, $campos);
    }

    /**
     * Lista de opciones. En el JSON va como [{"valor": "...", "texto": "..."}] porque jsonb no conserva el orden
     * de las claves de un objeto.
     *
     * @return array<string, string>
     */
    public static function lista(string $nombre, mixed $opciones): array
    {
        $lista = [];

        foreach (is_array($opciones) ? $opciones : [] as $opcion) {
            $valor = $opcion['valor'] ?? null;
            $texto = $opcion['texto'] ?? null;

            // Un valor numérico se volvería entero al usarlo como clave del arreglo.
            if (! is_string($valor) || preg_match('/\A[a-z][a-z0-9_]*\z/', $valor) !== 1 || ! is_string($texto) || $texto === '' || isset($lista[$valor])) {
                throw new PlantillaInvalida("Las opciones {$nombre} necesitan valor único (minúsculas) y texto.");
            }

            $lista[$valor] = $texto;
        }

        if ($lista === []) {
            throw new PlantillaInvalida("Faltan las opciones {$nombre}.");
        }

        return $lista;
    }

    /** @return list<Campo> */
    public function camposDe(string $seccion): array
    {
        return array_merge(...array_column($this->secciones[$seccion]['bloques'] ?? [], 'campos'));
    }
}
