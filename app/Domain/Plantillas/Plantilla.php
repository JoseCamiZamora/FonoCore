<?php

namespace App\Domain\Plantillas;

/**
 * Plantilla de un examen (plan §3.4): secciones → bloques → campos. PHP puro: se lee del JSON del repositorio o de
 * plantillas_examen.definicion y valida su estructura. Las claves de campo son únicas en toda la plantilla,
 * porque las respuestas se guardan en un solo nivel (clave => valor).
 *
 * Un bloque puede llevar un componente propio ("widget", HC-F3-03) antes de sus campos, o solo el componente.
 */
final readonly class Plantilla
{
    /**
     * @param  array<string, array{titulo: string, bloques: list<array{titulo: string|null, widget: Widget|null, campos: list<Campo>}>}>  $secciones
     * @param  array<string, Campo>  $campos
     * @param  array<string, string>  $widgets  Valor del widget => sección donde va
     */
    private function __construct(
        public string $clave,
        public int $version,
        public bool $esBorrador,
        public array $secciones,
        public array $campos,
        public array $widgets,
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
        $widgets = [];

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

                $widget = self::widget($claveSeccion, $bloque['widget'] ?? null, $widgets);

                if ($delBloque === [] && $widget === null) {
                    throw new PlantillaInvalida("La sección {$claveSeccion} tiene un bloque sin campos.");
                }

                if ($widget !== null) {
                    $widgets[$widget->value] = $claveSeccion;
                }

                $bloques[] = ['titulo' => $bloque['titulo'] ?? null, 'widget' => $widget, 'campos' => $delBloque];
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

        $sugerencias = array_filter(array_map(fn (Campo $c) => $c->sugerencia?->value, $campos));

        if (count($sugerencias) !== count(array_unique($sugerencias))) {
            throw new PlantillaInvalida('Una sugerencia solo puede ir en un campo.');
        }

        $conUmbrales = array_filter(array_keys($widgets), fn (string $w) => Widget::from($w)->necesitaUmbrales());

        if (($sugerencias !== [] || $conUmbrales !== []) && ! isset($widgets[Widget::Umbrales->value])) {
            throw new PlantillaInvalida('Las sugerencias, los resultados y la comparación con la base necesitan el bloque de umbrales.');
        }

        return new self($clave, $version, $datos['borrador'], $secciones, $campos, $widgets);
    }

    public function tiene(Widget $widget): bool
    {
        return isset($this->widgets[$widget->value]);
    }

    /** El campo que lleva esa sugerencia, si la plantilla la usa. */
    public function campoCon(Sugerencia $sugerencia): ?Campo
    {
        foreach ($this->campos as $campo) {
            if ($campo->sugerencia === $sugerencia) {
                return $campo;
            }
        }

        return null;
    }

    /** @param  array<string, string>  $usados */
    private static function widget(string $seccion, mixed $valor, array $usados): ?Widget
    {
        if ($valor === null) {
            return null;
        }

        $widget = Widget::tryFrom(is_string($valor) ? $valor : '')
            ?? throw new PlantillaInvalida("La sección {$seccion} usa un componente que no existe.");

        if (isset($usados[$widget->value])) {
            throw new PlantillaInvalida("El componente {$widget->value} está repetido.");
        }

        return $widget;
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
