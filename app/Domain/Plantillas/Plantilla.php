<?php

namespace App\Domain\Plantillas;

use App\Domain\Voz\CalculadoraVhi10;
use App\Domain\Voz\DominioVhi10;

/**
 * Plantilla de un examen (plan §3.4): secciones → bloques → campos. PHP puro: se lee del JSON del repositorio o de
 * plantillas_examen.definicion y valida su estructura. Las claves de campo son únicas en toda la plantilla,
 * porque las respuestas se guardan en un solo nivel (clave => valor).
 *
 * Un bloque puede llevar un componente propio ("widget", HC-F3-03) antes de sus campos, o solo el componente. El del
 * VHI-10 lleva además sus "preguntas" (HC-F4-01), para que su redacción quede versionada con la plantilla.
 */
final readonly class Plantilla
{
    /**
     * @param  array<string, array{titulo: string, bloques: list<array{titulo: string|null, widget: Widget|null, preguntas: array<int, array{texto: string, dominio: DominioVhi10}>, campos: list<Campo>}>}>  $secciones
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

                $bloques[] = ['titulo' => $bloque['titulo'] ?? null, 'widget' => $widget, 'preguntas' => self::preguntas($widget, $bloque['preguntas'] ?? null), 'campos' => $delBloque];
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

        $certificado = array_filter(array_map(fn (Campo $c) => $c->certificado?->value, $campos));

        if (count($certificado) !== count(array_unique($certificado))) {
            throw new PlantillaInvalida('Cada dato del certificado solo puede salir de un campo.');
        }

        $necesarios = array_filter([
            ...array_map(fn (string $w) => Widget::from($w)->necesita(), array_keys($widgets)),
            ...array_map(fn (string $s) => Sugerencia::from($s)->necesita(), array_values($sugerencias)),
        ]);

        foreach ($necesarios as $necesario) {
            if (! isset($widgets[$necesario->value])) {
                throw new PlantillaInvalida("Las sugerencias y los resultados necesitan el bloque de {$necesario->value}.");
            }
        }

        if (isset($widgets[Widget::Umbrales->value], $widgets[Widget::Vhi10->value])) {
            throw new PlantillaInvalida('Una plantilla no puede llevar a la vez los umbrales y el VHI-10.');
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

    /** El campo que lleva ese dato al certificado de la empresa, si la plantilla lo tiene. */
    public function campoDelCertificado(DatoCertificado $dato): ?Campo
    {
        foreach ($this->campos as $campo) {
            if ($campo->certificado === $dato) {
                return $campo;
            }
        }

        return null;
    }

    /**
     * Lo que se puede traer de una historia anterior (HC-F5-08): las secciones de antecedentes completas y las filas de
     * trabajos anteriores. Nada que se mida, se concluya o salga en el certificado.
     *
     * @return list<Campo>
     */
    public function camposQueSeTraen(): array
    {
        $traen = [];

        foreach (array_keys($this->secciones) as $seccion) {
            $campos = $this->camposDe($seccion);
            $deAntecedentes = array_filter($campos, fn (Campo $c) => $c->esAntecedente()) !== [];

            foreach ($campos as $campo) {
                if (($deAntecedentes || $campo->tipo === TipoCampo::Filas) && $campo->sugerencia === null && $campo->certificado === null) {
                    $traen[] = $campo;
                }
            }
        }

        return $traen;
    }

    /** @return array<int, array{texto: string, dominio: DominioVhi10}> pregunta (1 a 10) => texto y dominio */
    public function preguntasVhi10(): array
    {
        foreach ($this->secciones[$this->widgets[Widget::Vhi10->value] ?? '']['bloques'] ?? [] as $bloque) {
            if ($bloque['widget'] === Widget::Vhi10) {
                return $bloque['preguntas'];
            }
        }

        return [];
    }

    /** @return array<int, array{texto: string, dominio: DominioVhi10}> */
    private static function preguntas(?Widget $widget, mixed $preguntas): array
    {
        if ($widget !== Widget::Vhi10) {
            return $preguntas === null ? [] : throw new PlantillaInvalida('Solo el bloque del VHI-10 lleva preguntas.');
        }

        $lista = [];

        foreach (is_array($preguntas) ? array_values($preguntas) : [] as $i => $pregunta) {
            $texto = $pregunta['texto'] ?? null;
            $dominio = DominioVhi10::tryFrom(is_string($pregunta['dominio'] ?? null) ? $pregunta['dominio'] : '');

            if (! is_string($texto) || trim($texto) === '' || $dominio === null) {
                throw new PlantillaInvalida('Cada pregunta del VHI-10 necesita texto y dominio (funcional, fisico o emocional).');
            }

            $lista[$i + 1] = ['texto' => $texto, 'dominio' => $dominio];
        }

        if (count($lista) !== CalculadoraVhi10::PREGUNTAS) {
            throw new PlantillaInvalida('El VHI-10 necesita sus 10 preguntas.');
        }

        return $lista;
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
