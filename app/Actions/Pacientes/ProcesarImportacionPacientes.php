<?php

namespace App\Actions\Pacientes;

use App\Enums\EstadoImportacion;
use App\Imports\LecturaPacientes;
use App\Models\ImportacionPacientes;
use App\Models\Paciente;
use App\Support\Pacientes\ColumnasImportacion;
use App\Support\Pacientes\DatosPaciente;
use App\Support\Pacientes\ListasImportacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use RuntimeException;
use Throwable;

/**
 * Procesa un Excel de importación de pacientes (HC-F1-07; plan §4.2). La llama el trabajo en cola.
 *
 * - Todos los pacientes del archivo quedan con la empresa elegida como empresa actual.
 * - Nuevo: se crea con registro incompleto (sin foto); se completa en la sede.
 * - Existente (mismo tipo y número de documento): no se duplica; se cambia su empresa y solo se llenan los
 *   campos que tenía vacíos (decisión del 10 de diciembre de 2026).
 * - Fila con errores: se rechaza con sus motivos y las demás siguen. Un documento repetido dentro del archivo
 *   solo vale en su primera fila.
 * - Cada fila se guarda en su propia transacción; cada paciente queda en la auditoría.
 * - El archivo se borra al terminar, salga bien o mal.
 */
class ProcesarImportacionPacientes
{
    /** Cada cuántas filas se guarda el avance que ve la pantalla. */
    private const AVANCE_CADA = 25;

    private ListasImportacion $listas;

    public function __invoke(ImportacionPacientes $importacion): void
    {
        $this->listas = new ListasImportacion;
        $disco = Storage::disk((string) config('registro.disco_archivos'));

        $importacion->forceFill(['estado' => EstadoImportacion::Procesando])->save();

        try {
            $filas = $this->leer((string) $importacion->ruta_archivo);
            $importacion->forceFill(['total_filas' => count($filas)])->save();

            $vistos = [];
            $rechazos = [];
            $creados = 0;
            $actualizados = 0;

            foreach ($filas as $indice => [$numeroFila, $datos]) {
                $resultado = $this->procesarFila($importacion, $numeroFila, $datos, $vistos);

                match ($resultado['tipo']) {
                    'creado' => $creados++,
                    'actualizado' => $actualizados++,
                    default => $rechazos[] = $resultado['rechazo'],
                };

                if (($indice + 1) % self::AVANCE_CADA === 0) {
                    $importacion->forceFill(['procesadas' => $indice + 1, 'creados' => $creados, 'actualizados' => $actualizados, 'rechazados' => count($rechazos)])->save();
                }
            }

            $importacion->forceFill([
                'estado' => EstadoImportacion::Terminada,
                'procesadas' => count($filas),
                'creados' => $creados,
                'actualizados' => $actualizados,
                'rechazados' => count($rechazos),
                'rechazos' => $rechazos,
                'terminada_en' => now(),
            ])->save();
        } catch (RuntimeException $e) {
            $this->fallar($importacion, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('La importación de pacientes falló', ['importacion' => $importacion->id, 'error' => $e->getMessage()]);
            $this->fallar($importacion, 'No se pudo leer el archivo. Revise que sea la plantilla de FonoCore en formato .xlsx.');
        } finally {
            if ($importacion->ruta_archivo !== null) {
                $disco->delete($importacion->ruta_archivo);
                $importacion->forceFill(['ruta_archivo' => null])->save();
            }
        }
    }

    /**
     * Filas con datos, cada una con su número en Excel y sus valores por campo.
     *
     * @return list<array{int, array<string, mixed>}>
     *
     * @throws RuntimeException si faltan columnas obligatorias o el archivo pasa del límite de filas.
     */
    private function leer(string $ruta): array
    {
        // A través del disco: en producción el disco privado es almacenamiento de objetos, sin ruta local.
        $hojas = Excel::toArray(new LecturaPacientes, $ruta, (string) config('registro.disco_archivos'));
        $hoja = $hojas[0] ?? [];
        $encabezados = array_shift($hoja) ?? [];
        $mapa = ColumnasImportacion::mapa(array_values($encabezados));

        $faltan = array_diff(ColumnasImportacion::obligatorios(), $mapa);
        if ($faltan !== []) {
            $nombres = array_map(
                fn (array $columna) => $columna['encabezado'],
                array_filter(ColumnasImportacion::COLUMNAS, fn (array $columna) => in_array($columna['campo'], $faltan, true)),
            );

            throw new RuntimeException('Faltan columnas obligatorias: '.implode(', ', $nombres).'. Use la plantilla de FonoCore.');
        }

        $filas = [];
        foreach ($hoja as $posicion => $celdas) {
            $datos = [];
            foreach ($mapa as $columna => $campo) {
                $datos[$campo] = $celdas[$columna] ?? null;
            }

            if (array_filter($datos, fn (mixed $valor) => $valor !== null && trim((string) $valor) !== '') !== []) {
                $filas[] = [$posicion + 2, $datos];
            }
        }

        $maximo = (int) config('registro.importacion_max_filas');
        if (count($filas) > $maximo) {
            throw new RuntimeException('El archivo tiene '.count($filas)." filas; el máximo es {$maximo}. Divídalo en varios archivos.");
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $celdas
     * @param  array<string, int>  $vistos  documento => fila donde apareció primero
     * @return array{tipo: 'creado'|'actualizado'|'rechazado', rechazo?: array{fila: int, documento: string, motivos: list<string>}}
     */
    private function procesarFila(ImportacionPacientes $importacion, int $numeroFila, array $celdas, array &$vistos): array
    {
        $motivos = [];
        $datos = $this->convertir($celdas, $motivos);
        $documentoTexto = trim($this->texto($celdas['tipo_documento_id'] ?? null).' '.$this->texto($celdas['numero_documento'] ?? null));

        $limpios = DatosPaciente::normalizar($datos + ['empresa_id' => $importacion->empresa_id, 'es_independiente' => false]);
        $clave = $limpios['tipo_documento_id'].'|'.$limpios['numero_documento'];

        if ($limpios['tipo_documento_id'] !== null && $limpios['numero_documento'] !== null) {
            if (isset($vistos[$clave])) {
                $motivos[] = "Documento repetido: ya viene en la fila {$vistos[$clave]}.";
            } else {
                $vistos[$clave] = $numeroFila;
            }
        }

        $existente = $limpios['tipo_documento_id'] !== null && $limpios['numero_documento'] !== null
            ? Paciente::query()->where('tipo_documento_id', $limpios['tipo_documento_id'])->where('numero_documento', $limpios['numero_documento'])->first()
            : null;

        $validador = Validator::make($limpios, DatosPaciente::reglasImportacion($limpios, $existente), DatosPaciente::mensajes(), DatosPaciente::atributos());
        foreach ($validador->errors()->all() as $mensaje) {
            $motivos[] = $mensaje;
        }

        if ($motivos !== []) {
            return ['tipo' => 'rechazado', 'rechazo' => ['fila' => $numeroFila, 'documento' => $documentoTexto, 'motivos' => array_values(array_unique($motivos))]];
        }

        try {
            return DB::transaction(fn () => ['tipo' => $this->guardar($importacion, $limpios, $existente)]);
        } catch (UniqueConstraintViolationException) {
            return ['tipo' => 'rechazado', 'rechazo' => ['fila' => $numeroFila, 'documento' => $documentoTexto, 'motivos' => ['Alguien registró este documento mientras se importaba. Vuelva a importar la fila.']]];
        }
    }

    /**
     * @param  array<string, mixed>  $limpios
     * @return 'creado'|'actualizado'
     */
    private function guardar(ImportacionPacientes $importacion, array $limpios, ?Paciente $existente): string
    {
        $campos = array_column(ColumnasImportacion::COLUMNAS, 'campo');

        if ($existente === null) {
            $paciente = new Paciente(array_intersect_key($limpios, array_flip($campos)));
            $paciente->forceFill(['empresa_id' => $importacion->empresa_id, 'es_independiente' => false]);
            $paciente->registro_completo = DatosPaciente::estaCompleto($paciente);
            $paciente->save();

            return 'creado';
        }

        // Solo se llenan los vacíos: lo que ya estaba registrado no se sobrescribe.
        foreach ($campos as $campo) {
            $actual = $existente->getAttribute($campo);
            if (($actual === null || $actual === '') && $limpios[$campo] !== null) {
                $existente->setAttribute($campo, $limpios[$campo]);
            }
        }

        $existente->forceFill(['empresa_id' => $importacion->empresa_id, 'es_independiente' => false]);
        $existente->registro_completo = DatosPaciente::estaCompleto($existente);
        $existente->save();

        return 'actualizado';
    }

    /**
     * Convierte las celdas a los valores del paciente: listas a su id, fechas de Excel a AAAA-MM-DD y números
     * a texto sin decimales. Lo que no existe en una lista va a $motivos.
     *
     * @param  array<string, mixed>  $celdas
     * @param  list<string>  $motivos
     * @return array<string, mixed>
     */
    private function convertir(array $celdas, array &$motivos): array
    {
        $datos = [];

        foreach (ColumnasImportacion::COLUMNAS as $columna) {
            $campo = $columna['campo'];
            $texto = $this->texto($celdas[$campo] ?? null);

            if ($texto === '') {
                $datos[$campo] = null;

                continue;
            }

            if ($campo === 'fecha_nacimiento') {
                $datos[$campo] = $this->fecha($celdas[$campo], $texto);

                continue;
            }

            $lista = $campo === 'municipio_id' ? 'municipios' : $columna['lista'];

            if ($lista === null) {
                $datos[$campo] = $texto;

                continue;
            }

            $valor = $this->listas->buscar($lista, $texto);

            if ($valor === null) {
                $motivos[] = $campo === 'municipio_id'
                    ? "Ciudad «{$texto}»: no es un código DIVIPOLA de 5 dígitos."
                    : "{$columna['encabezado']} «{$texto}» no existe. Use un valor de la lista.";
            }

            $datos[$campo] = $valor;
        }

        return $datos;
    }

    /** Texto de una celda: los números enteros sin «.0» (Excel guarda los documentos como números). */
    private function texto(mixed $valor): string
    {
        if (is_float($valor) && floor($valor) === $valor && abs($valor) < 1e15) {
            return (string) (int) $valor;
        }

        return is_scalar($valor) ? trim((string) $valor) : '';
    }

    /**
     * Fecha de nacimiento: celda con formato de fecha (número de Excel), AAAA-MM-DD o DD/MM/AAAA.
     * Si no se entiende, se deja como vino y la validación la rechaza con su mensaje.
     */
    private function fecha(mixed $valor, string $texto): string
    {
        if (is_numeric($valor) && (float) $valor > 0 && (float) $valor < 100000) {
            return CarbonImmutable::instance(FechaExcel::excelToDateTimeObject((float) $valor))->format('Y-m-d');
        }

        foreach (['!Y-m-d', '!d/m/Y', '!Y/m/d', '!d-m-Y'] as $formato) {
            try {
                $fecha = CarbonImmutable::createFromFormat($formato, $texto);
            } catch (Throwable) {
                continue;
            }

            if ($fecha !== null && $fecha->format(ltrim($formato, '!')) === $texto) {
                return $fecha->format('Y-m-d');
            }
        }

        return $texto;
    }

    private function fallar(ImportacionPacientes $importacion, string $mensaje): void
    {
        $importacion->forceFill([
            'estado' => EstadoImportacion::Fallida,
            'error' => $mensaje,
            'terminada_en' => now(),
        ])->save();
    }
}
