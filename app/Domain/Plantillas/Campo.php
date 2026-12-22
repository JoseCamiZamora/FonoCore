<?php

namespace App\Domain\Plantillas;

/**
 * Campo de una plantilla (plan §3.4). Se construye desde el JSON y valida que esté bien escrito.
 */
final readonly class Campo
{
    /** Claves de los datos de los componentes propios (App\Support\Examenes\WidgetsHistoria). */
    private const RESERVADAS = ['equipo_id', 'umbrales', 'diagnosticos', 'recomendaciones', 'vhi10', 'remisiones', 'examen', 'motivo_remision'];

    private const CLAVES = ['clave', 'tipo', 'etiqueta', 'obligatorio', 'opciones', 'estilo', 'min', 'max', 'paso', 'ayuda', 'si', 'columnas', 'sugerencia', 'certificado', 'resultados', 'impreso'];

    /**
     * @param  array<string, string>  $opciones  valor => texto, en el orden de la plantilla
     * @param  array{campo: string, valor: string}|null  $si  Solo aplica si otro campo tiene ese valor
     * @param  list<self>  $columnas  Columnas de un campo de filas
     * @param  Sugerencia|null  $sugerencia  Regla que propone la respuesta (solo campos de opción)
     * @param  DatoCertificado|null  $certificado  Lo que lleva al certificado de la empresa; null = no sale
     * @param  array<string, ResultadoCertificado>  $resultados  opción => resultado que ve la empresa
     * @param  bool  $impreso  Sale en el PDF de la historia; false en los que solo dicen cómo armarlo
     */
    private function __construct(
        public string $clave,
        public TipoCampo $tipo,
        public string $etiqueta,
        public bool $obligatorio,
        public array $opciones,
        public bool $enBotones,
        public int|float|null $min,
        public int|float|null $max,
        public int|float|null $paso,
        public ?string $ayuda,
        public ?array $si,
        public array $columnas,
        public ?Sugerencia $sugerencia = null,
        public ?DatoCertificado $certificado = null,
        public array $resultados = [],
        public bool $impreso = true,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, array<string, string>>  $listas  Listas de opciones compartidas de la plantilla
     */
    public static function desde(array $datos, array $listas): self
    {
        $clave = is_string($datos['clave'] ?? null) ? $datos['clave'] : '';

        if (preg_match('/\A[a-z][a-z0-9_]{0,59}\z/', $clave) !== 1) {
            throw new PlantillaInvalida("Clave de campo no válida: \"{$clave}\". Use minúsculas, números y guion bajo.");
        }

        if (in_array($clave, self::RESERVADAS, true)) {
            throw new PlantillaInvalida("La clave {$clave} es de un componente propio: use otra.");
        }

        if (($sobran = array_diff(array_keys($datos), self::CLAVES)) !== []) {
            throw new PlantillaInvalida("El campo {$clave} tiene propiedades que no existen: ".implode(', ', $sobran).'.');
        }

        $tipo = TipoCampo::tryFrom((string) ($datos['tipo'] ?? ''))
            ?? throw new PlantillaInvalida("El campo {$clave} tiene un tipo que no existe.");
        $etiqueta = trim((string) ($datos['etiqueta'] ?? ''));

        if ($etiqueta === '') {
            throw new PlantillaInvalida("El campo {$clave} no tiene etiqueta.");
        }

        $sugerencia = self::sugerencia($clave, $tipo, $datos['sugerencia'] ?? null);
        $opciones = self::opciones($clave, $tipo, $datos['opciones'] ?? null, $listas);

        if ($sugerencia !== null && array_diff(array_keys($opciones), $sugerencia->valores()) + array_diff($sugerencia->valores(), array_keys($opciones)) !== []) {
            throw new PlantillaInvalida("Las opciones del campo {$clave} deben ser las de la sugerencia {$sugerencia->value}: ".implode(', ', $sugerencia->valores()).'.');
        }

        $certificado = self::certificado($clave, $tipo, $datos);

        return new self(
            clave: $clave,
            tipo: $tipo,
            etiqueta: $etiqueta,
            obligatorio: ($datos['obligatorio'] ?? false) === true,
            opciones: $opciones,
            enBotones: ($datos['estilo'] ?? null) === 'botones',
            min: $datos['min'] ?? null,
            max: $datos['max'] ?? null,
            paso: $datos['paso'] ?? null,
            ayuda: $datos['ayuda'] ?? null,
            si: self::condicion($clave, $datos['si'] ?? null),
            columnas: self::columnas($clave, $tipo, $datos['columnas'] ?? null, $listas),
            sugerencia: $sugerencia,
            certificado: $certificado,
            resultados: $certificado === DatoCertificado::Resultado ? self::resultados($clave, $opciones, $datos['resultados']) : [],
            impreso: ($datos['impreso'] ?? true) !== false,
        );
    }

    /**
     * El campo aplica con estas respuestas (los que dependen de otro solo se piden si ese tiene el valor esperado).
     *
     * @param  array<string, mixed>  $respuestas
     */
    public function aplica(array $respuestas): bool
    {
        if ($this->si === null) {
            return true;
        }

        $valor = $respuestas[$this->si['campo']] ?? null;

        return is_array($valor) ? in_array($this->si['valor'], $valor, true) : $valor === $this->si['valor'];
    }

    /** Antecedente: se responde Negativo o Positivo, y nada más. */
    public function esAntecedente(): bool
    {
        $valores = array_keys($this->opciones);
        sort($valores);

        return $this->tipo === TipoCampo::Opcion && $valores === ['negativo', 'positivo'];
    }

    /**
     * Hallazgo del examen que se responde Normal o Anormal (otoscopia, órganos). No lo es un resultado que propone el
     * sistema o que ve la empresa: esos se deciden siempre uno por uno.
     */
    public function esHallazgo(): bool
    {
        return $this->tipo === TipoCampo::Opcion
            && $this->sugerencia === null
            && $this->certificado === null
            && isset($this->opciones['normal'], $this->opciones['anormal'])
            && array_diff(array_keys($this->opciones), ['normal', 'anormal', 'no_se_evalua']) === [];
    }

    public function maximoDeFilas(): int
    {
        return (int) ($this->max ?? ReglasValidacion::MAX_FILAS);
    }

    /** El valor como se lee en pantalla, o null si no hay respuesta. Las filas no tienen texto único. */
    public function texto(mixed $valor): ?string
    {
        if ($valor === null || $valor === '' || $valor === []) {
            return null;
        }

        return match ($this->tipo) {
            TipoCampo::Opcion => $this->opciones[(string) $valor] ?? (string) $valor,
            TipoCampo::Casillas => implode(', ', array_map(fn ($v) => $this->opciones[$v] ?? $v, (array) $valor)),
            TipoCampo::Numero => str_replace('.', ',', (string) $valor),
            TipoCampo::Fecha => implode('/', array_reverse(explode('-', (string) $valor))),
            TipoCampo::Filas => null,
            default => (string) $valor,
        };
    }

    /**
     * @param  array<string, array<string, string>>  $listas
     * @return array<string, string>
     */
    private static function opciones(string $clave, TipoCampo $tipo, mixed $opciones, array $listas): array
    {
        if (! $tipo->tieneOpciones()) {
            return [];
        }

        if (is_string($opciones)) {
            return $listas[$opciones] ?? throw new PlantillaInvalida("El campo {$clave} usa una lista que no existe: {$opciones}.");
        }

        return Plantilla::lista("del campo {$clave}", $opciones);
    }

    private static function sugerencia(string $clave, TipoCampo $tipo, mixed $sugerencia): ?Sugerencia
    {
        if ($sugerencia === null) {
            return null;
        }

        if ($tipo !== TipoCampo::Opcion) {
            throw new PlantillaInvalida("Solo un campo de opción puede tener sugerencia ({$clave}).");
        }

        return Sugerencia::tryFrom(is_string($sugerencia) ? $sugerencia : '')
            ?? throw new PlantillaInvalida("El campo {$clave} usa una sugerencia que no existe.");
    }

    /** @param  array<string, mixed>  $datos */
    private static function certificado(string $clave, TipoCampo $tipo, array $datos): ?DatoCertificado
    {
        $valor = $datos['certificado'] ?? null;
        $certificado = $valor === null ? null : (DatoCertificado::tryFrom(is_string($valor) ? $valor : '')
            ?? throw new PlantillaInvalida("El campo {$clave} lleva al certificado un dato que no existe."));

        $valido = match ($certificado) {
            // La empresa siempre recibe un resultado: el campo tiene que responderse en todas las historias.
            DatoCertificado::Resultado => $tipo === TipoCampo::Opcion && is_array($datos['resultados'] ?? null)
                && ($datos['obligatorio'] ?? false) === true && ($datos['si'] ?? null) === null,
            DatoCertificado::Restricciones => $tipo === TipoCampo::TextoLargo && ! isset($datos['resultados']),
            null => ! isset($datos['resultados']),
        };

        return $valido ? $certificado : throw new PlantillaInvalida(
            "Revise el certificado del campo {$clave}: el resultado va en una opción obligatoria y sin condición, con sus \"resultados\"; las restricciones, en un texto_largo."
        );
    }

    /**
     * Cada opción del campo debe decir qué resultado ve la empresa.
     *
     * @param  array<string, string>  $opciones
     * @param  array<array-key, mixed>  $resultados
     * @return array<string, ResultadoCertificado>
     */
    private static function resultados(string $clave, array $opciones, array $resultados): array
    {
        if (array_diff_key($opciones, $resultados) !== [] || array_diff_key($resultados, $opciones) !== []) {
            throw new PlantillaInvalida("Los resultados del campo {$clave} deben cubrir exactamente sus opciones.");
        }

        return array_map(fn (mixed $r) => ResultadoCertificado::tryFrom(is_string($r) ? $r : '')
            ?? throw new PlantillaInvalida("El campo {$clave} usa un resultado que no existe: normal, anormal o no_concluyente."), $resultados);
    }

    /** @return array{campo: string, valor: string}|null */
    private static function condicion(string $clave, mixed $si): ?array
    {
        if ($si === null) {
            return null;
        }

        if (! is_array($si) || ! is_string($si['campo'] ?? null) || ! is_string($si['valor'] ?? null)) {
            throw new PlantillaInvalida("La condición del campo {$clave} necesita campo y valor.");
        }

        return ['campo' => $si['campo'], 'valor' => $si['valor']];
    }

    /**
     * @param  array<string, array<string, string>>  $listas
     * @return list<self>
     */
    private static function columnas(string $clave, TipoCampo $tipo, mixed $columnas, array $listas): array
    {
        if ($tipo !== TipoCampo::Filas) {
            return [];
        }

        if (! is_array($columnas) || $columnas === []) {
            throw new PlantillaInvalida("El campo {$clave} necesita columnas.");
        }

        $lista = array_map(fn ($c) => self::desde((array) $c, $listas), array_values($columnas));

        foreach ($lista as $columna) {
            if (in_array($columna->tipo, [TipoCampo::Filas, TipoCampo::Casillas, TipoCampo::TextoLargo], true) || $columna->si !== null || $columna->sugerencia !== null || $columna->certificado !== null) {
                throw new PlantillaInvalida("La columna {$columna->clave} del campo {$clave} no puede ser de ese tipo ni tener condición, sugerencia ni certificado.");
            }
        }

        return $lista;
    }
}
