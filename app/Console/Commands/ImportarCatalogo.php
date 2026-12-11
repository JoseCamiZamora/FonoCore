<?php

namespace App\Console\Commands;

use App\Enums\CatalogoImportable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use SplFileObject;

/**
 * Importa un catálogo oficial desde CSV de forma idempotente:
 * - Inserta los códigos nuevos y actualiza los existentes (por "codigo"); nunca duplica.
 * - Todo o nada: si una sola fila es inválida no se escribe nada.
 * - Nunca borra: con --desactivar-ausentes, lo que no viene en el archivo queda activo = false.
 * - Las opciones propias de FonoCore (es_del_sistema, p. ej. la EPS "No recuerda") no se tocan ni se desactivan.
 * - Cada registro guarda fuente, versión e instante de importación (trazabilidad).
 *
 * Formato: primera fila con encabezados; columnas obligatorias "codigo" y "nombre";
 * "nit" opcional para EPS, ARL y AFP; las de CatalogoImportable::columnasExtra() obligatorias
 * para CIE-11 (uri, capitulo, es_hoja, es_residual), denominaciones CUOC (ocupacion), municipios
 * (departamento) y EPS (regimen, codigos_alternos, codigos_movilidad).
 * Las demás columnas se ignoran.
 */
class ImportarCatalogo extends Command
{
    protected $signature = 'catalogos:importar
        {catalogo : cie10, cie11, cuoc, cuoc-denominaciones, eps, arl, afp, tipos-documento, paises, sexos, grupos-etnicos, departamentos o municipios}
        {archivo : Ruta del archivo CSV}
        {--fuente= : Entidad y documento de origen, p. ej. "MinSalud - Tabla de referencia CIE10 SISPRO"}
        {--version-fuente= : Versión o fecha de publicación de la fuente}
        {--delimitador=, : Separador de columnas}
        {--codificacion=UTF-8 : Codificación del archivo (UTF-8, ISO-8859-1, Windows-1252)}
        {--desactivar-ausentes : Marca como inactivos los códigos que no vienen en el archivo}
        {--simular : Valida y muestra el resultado sin guardar nada}';

    protected $description = 'Importa o actualiza un catálogo oficial (CIE-10, CIE-11, CUOC, EPS, ARL, AFP, tablas de SISPRO, DIVIPOLA) desde CSV';

    private const LOTE = 500;

    private const MAX_ERRORES_MOSTRADOS = 20;

    /** @var array<string, int>|null Códigos CUOC => id, cargados una vez por importación. */
    private ?array $ocupaciones = null;

    /** @var array<string, int>|null Códigos de departamento => id, cargados una vez por importación. */
    private ?array $departamentos = null;

    public function handle(): int
    {
        // Artisan reutiliza la instancia del comando: cada importación lee de nuevo las tablas padre.
        $this->ocupaciones = null;
        $this->departamentos = null;

        $catalogo = CatalogoImportable::tryFrom((string) $this->argument('catalogo'));
        if ($catalogo === null) {
            $this->error('Catálogo no válido. Opciones: '.implode(', ', CatalogoImportable::valores()).'.');

            return self::FAILURE;
        }

        $fuente = trim((string) $this->option('fuente'));
        $version = trim((string) $this->option('version-fuente'));
        if ($fuente === '' || $version === '') {
            $this->error('Debes indicar --fuente y --version-fuente: son la trazabilidad del catálogo.');

            return self::FAILURE;
        }

        $ruta = (string) $this->argument('archivo');
        if (! is_file($ruta) || ! is_readable($ruta)) {
            $this->error("No se puede leer el archivo: {$ruta}");

            return self::FAILURE;
        }

        $solicitada = (string) $this->option('codificacion');
        $codificacion = collect(mb_list_encodings())->first(fn (string $e) => strcasecmp($e, $solicitada) === 0);
        if ($codificacion === null) {
            $this->error("Codificación no soportada: {$solicitada}");

            return self::FAILURE;
        }

        [$filas, $errores] = $this->leer($ruta, $catalogo, (string) $this->option('delimitador'), $codificacion);

        if ($errores !== []) {
            $this->error(sprintf('El archivo tiene %d error(es). No se importó nada.', count($errores)));
            foreach (array_slice($errores, 0, self::MAX_ERRORES_MOSTRADOS) as $error) {
                $this->line("  - {$error}");
            }
            if (count($errores) > self::MAX_ERRORES_MOSTRADOS) {
                $this->line(sprintf('  ... y %d más.', count($errores) - self::MAX_ERRORES_MOSTRADOS));
            }

            return self::FAILURE;
        }

        if ($filas === []) {
            $this->error('El archivo no tiene filas de datos. No se importó nada.');

            return self::FAILURE;
        }

        $reservados = $this->codigosReservados($catalogo, array_map(strval(...), array_keys($filas)));
        if ($reservados !== []) {
            $this->error('El archivo trae códigos reservados para opciones del sistema: '.implode(', ', $reservados).'. No se importó nada.');

            return self::FAILURE;
        }

        $resumen = $this->guardar($catalogo, $filas, $fuente, $version, (bool) $this->option('desactivar-ausentes'), (bool) $this->option('simular'));

        $this->table(['Catálogo', 'Filas', 'Nuevos', 'Actualizados', 'Desactivados'], [[
            $catalogo->value, count($filas), $resumen['nuevos'], $resumen['actualizados'], $resumen['desactivados'],
        ]]);

        if ($this->option('simular')) {
            $this->warn('Simulación: no se guardó ningún cambio.');

            return self::SUCCESS;
        }

        Log::info('Catálogo importado', ['catalogo' => $catalogo->value, 'fuente' => $fuente, 'version_fuente' => $version, 'archivo' => basename($ruta)] + $resumen);
        $this->info('Importación completada.');

        return self::SUCCESS;
    }

    /**
     * @return array{0: array<string, array<string, string|null>>, 1: list<string>}
     */
    private function leer(string $ruta, CatalogoImportable $catalogo, string $delimitador, string $codificacion): array
    {
        $archivo = new SplFileObject($ruta, 'r');
        $archivo->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);
        $archivo->setCsvControl($delimitador, '"', '');

        $filas = [];
        $errores = [];
        $columnas = null;

        foreach ($archivo as $indice => $celdas) {
            $linea = $indice + 1;

            if (! is_array($celdas) || $celdas === [null]) {
                continue;
            }

            $celdas = array_map(fn ($valor) => $this->normalizarTexto((string) $valor, $codificacion), $celdas);

            if ($columnas === null) {
                $columnas = $this->leerEncabezados($celdas, $catalogo);
                if (is_string($columnas)) {
                    return [[], [$columnas]];
                }

                continue;
            }

            $codigo = mb_strtoupper($celdas[$columnas['codigo']] ?? '');
            $nombre = $celdas[$columnas['nombre']] ?? '';
            $nit = isset($columnas['nit']) ? ($celdas[$columnas['nit']] ?? '') : '';

            if ($codigo === '' || ! preg_match('/^[A-Z0-9][A-Z0-9.\-]{0,19}$/', $codigo)) {
                $errores[] = "Línea {$linea}: código vacío o inválido (\"{$codigo}\").";

                continue;
            }
            if ($nombre === '' || mb_strlen($nombre) > 500) {
                $errores[] = "Línea {$linea}: nombre vacío o de más de 500 caracteres (código {$codigo}).";

                continue;
            }
            if (mb_strlen($nit) > 20) {
                $errores[] = "Línea {$linea}: NIT de más de 20 caracteres (código {$codigo}).";

                continue;
            }
            if (isset($filas[$codigo])) {
                $errores[] = "Línea {$linea}: el código {$codigo} está repetido en el archivo.";

                continue;
            }

            $extras = $this->leerExtras($catalogo, $columnas, $celdas, $linea, $codigo);
            if (is_string($extras)) {
                $errores[] = $extras;

                continue;
            }

            $filas[$codigo] = ['codigo' => $codigo, 'nombre' => $nombre]
                + ($catalogo->llevaNit() ? ['nit' => $nit === '' ? null : $nit] : [])
                + $extras;
        }

        if ($columnas === null) {
            return [[], ['El archivo está vacío.']];
        }

        return [$filas, $errores];
    }

    /**
     * @param  list<string>  $celdas
     * @return array<string, int>|string Índice de cada columna, o el mensaje de error.
     */
    private function leerEncabezados(array $celdas, CatalogoImportable $catalogo): array|string
    {
        $encabezados = array_map(fn (string $e) => mb_strtolower($e), $celdas);
        $columnas = [];

        foreach (['codigo', 'nombre', ...($catalogo->llevaNit() ? ['nit'] : []), ...$catalogo->columnasExtra()] as $nombre) {
            $posicion = array_search($nombre, $encabezados, true);
            if ($posicion !== false) {
                $columnas[$nombre] = $posicion;
            }
        }

        if (! isset($columnas['codigo'], $columnas['nombre'])) {
            return 'La primera fila debe tener los encabezados "codigo" y "nombre". Encontrados: '.implode(', ', $celdas).'.';
        }

        $faltantes = array_diff($catalogo->columnasExtra(), array_keys($columnas));
        if ($faltantes !== []) {
            return sprintf('Al catálogo %s le faltan las columnas: %s.', $catalogo->value, implode(', ', $faltantes));
        }

        return $columnas;
    }

    /**
     * Valida y convierte las columnas propias del catálogo (CatalogoImportable::columnasExtra()).
     *
     * @param  array<string, int>  $columnas
     * @param  list<string>  $celdas
     * @return array<string, string|int|bool|null>|string Valores para guardar, o el mensaje de error.
     */
    private function leerExtras(CatalogoImportable $catalogo, array $columnas, array $celdas, int $linea, string $codigo): array|string
    {
        $extras = [];

        foreach ($catalogo->columnasExtra() as $columna) {
            $valor = $celdas[$columnas[$columna]] ?? '';
            $error = "Línea {$linea}: valor inválido en \"{$columna}\" (código {$codigo}).";

            switch ($columna) {
                case 'uri':
                    if (! preg_match('#^https?://id\.who\.int/icd/\S{1,170}$#', $valor)) {
                        return $error;
                    }
                    $extras['uri'] = $valor;
                    break;
                case 'capitulo':
                    if (! preg_match('/^[0-9]{2}$/', $valor)) {
                        return $error;
                    }
                    $extras['capitulo'] = $valor;
                    break;
                case 'es_hoja':
                case 'es_residual':
                    $booleano = filter_var($valor, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
                    if ($booleano === null || $valor === '') {
                        return $error;
                    }
                    $extras[$columna] = $booleano;
                    break;
                case 'regimen':
                    if (! in_array($valor, ['contributivo', 'subsidiado', 'ambos'], true)) {
                        return $error;
                    }
                    $extras['regimen'] = $valor;
                    break;
                case 'codigos_alternos':
                case 'codigos_movilidad':
                    if (! preg_match('/^[A-Z0-9, ]{0,100}$/', $valor)) {
                        return $error;
                    }
                    $extras[$columna] = $valor === '' ? null : $valor;
                    break;
                case 'ocupacion':
                    $ocupacion = $this->ocupaciones()[mb_strtoupper($valor)] ?? null;
                    if ($ocupacion === null) {
                        return "Línea {$linea}: la ocupación \"{$valor}\" no existe en la CUOC; importe primero el catálogo cuoc (código {$codigo}).";
                    }
                    $extras['cuoc_id'] = $ocupacion;
                    break;
                case 'departamento':
                    $departamento = $this->departamentos()[$valor] ?? null;
                    if ($departamento === null) {
                        return "Línea {$linea}: el departamento \"{$valor}\" no existe en la DIVIPOLA; importe primero el catálogo departamentos (código {$codigo}).";
                    }
                    if (! str_starts_with($codigo, $valor)) {
                        return "Línea {$linea}: el municipio {$codigo} no pertenece al departamento {$valor}.";
                    }
                    $extras['departamento_id'] = $departamento;
                    break;
            }
        }

        return $extras;
    }

    /**
     * Códigos CUOC importados => id, para enlazar las denominaciones.
     *
     * @return array<string, int>
     */
    private function ocupaciones(): array
    {
        return $this->ocupaciones ??= DB::table('cuoc')->pluck('id', 'codigo')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Códigos del archivo que ya usa una opción propia de FonoCore (es_del_sistema): no se pueden sobrescribir.
     *
     * @param  list<string>  $codigos
     * @return list<string>
     */
    private function codigosReservados(CatalogoImportable $catalogo, array $codigos): array
    {
        if (! $catalogo->tieneOpcionesDelSistema()) {
            return [];
        }

        $tabla = (new ($catalogo->modelo()))->getTable();

        return DB::table($tabla)->where('es_del_sistema', true)->whereIn('codigo', $codigos)->pluck('codigo')->map(fn ($c) => (string) $c)->values()->all();
    }

    /**
     * Códigos de departamento importados => id, para enlazar los municipios.
     *
     * @return array<string, int>
     */
    private function departamentos(): array
    {
        return $this->departamentos ??= DB::table('departamentos')->pluck('id', 'codigo')->map(fn ($id) => (int) $id)->all();
    }

    private function normalizarTexto(string $valor, string $codificacion): string
    {
        // El BOM de UTF-8 (lo agrega Excel en "CSV UTF-8") se quita antes de cualquier conversión.
        $valor = str_starts_with($valor, "\xEF\xBB\xBF") ? substr($valor, 3) : $valor;

        if ($codificacion !== 'UTF-8') {
            $valor = mb_convert_encoding($valor, 'UTF-8', $codificacion);
        }

        if (! mb_check_encoding($valor, 'UTF-8')) {
            $valor = mb_scrub($valor, 'UTF-8');
        }

        return trim(preg_replace('/\s+/u', ' ', $valor) ?? $valor);
    }

    /**
     * @param  array<string, array<string, string|null>>  $filas
     * @return array{nuevos: int, actualizados: int, desactivados: int}
     */
    private function guardar(CatalogoImportable $catalogo, array $filas, string $fuente, string $version, bool $desactivarAusentes, bool $simular): array
    {
        $modelo = $catalogo->modelo();
        $tabla = (new $modelo)->getTable();
        $marca = Carbon::now();
        $resumen = ['nuevos' => 0, 'actualizados' => 0, 'desactivados' => 0];

        DB::beginTransaction();

        try {
            foreach (array_chunk($filas, self::LOTE) as $lote) {
                $existentes = DB::table($tabla)->whereIn('codigo', array_column($lote, 'codigo'))->count();
                $resumen['actualizados'] += $existentes;
                $resumen['nuevos'] += count($lote) - $existentes;

                $registros = array_map(fn (array $fila) => $fila + [
                    'activo' => true,
                    'fuente' => $fuente,
                    'version_fuente' => $version,
                    'importado_en' => $marca,
                    'created_at' => $marca,
                    'updated_at' => $marca,
                ], $lote);

                DB::table($tabla)->upsert(
                    $registros,
                    ['codigo'],
                    array_values(array_diff(array_keys($registros[0]), ['codigo', 'created_at'])),
                );
            }

            if ($desactivarAusentes) {
                // Un solo parámetro de tipo arreglo (sin límite de cantidad de códigos). Es seguro armar
                // el literal porque cada código ya pasó la validación ^[A-Z0-9][A-Z0-9.\-]*$.
                $codigos = '{'.implode(',', array_keys($filas)).'}';

                $resumen['desactivados'] = DB::table($tabla)
                    ->where('activo', true)
                    ->when($catalogo->tieneOpcionesDelSistema(), fn ($q) => $q->where('es_del_sistema', false))
                    ->whereRaw('NOT (codigo = ANY (?::text[]))', [$codigos])
                    ->update(['activo' => false, 'updated_at' => $marca]);
            }

            $simular ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $resumen;
    }
}
