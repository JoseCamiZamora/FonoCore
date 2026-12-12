<?php

namespace App\Actions\Pacientes;

use App\Models\Paciente;
use App\Support\Pacientes\CompresorFoto;
use App\Support\Pacientes\DatosPaciente;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Base de RegistrarPaciente y ActualizarPaciente (HC-F1-04): limpia, valida y guarda en una transacción.
 *
 * - Valida otra vez aunque el formulario ya lo haya hecho: la Acción no confía en quien la llama.
 * - La foto se comprime y va al disco privado; la anterior no se borra (pudo quedar en historias ya
 *   cerradas). Lo mismo el certificado de discapacidad.
 * - Si se desmarca la discapacidad, el paciente deja de tener certificado, pero el archivo se conserva.
 * - Si dos personas registran el mismo documento a la vez, el índice único gana y el error vuelve
 *   como error de validación del número de documento.
 */
abstract class GuardarPaciente
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    protected function guardar(Paciente $paciente, array $datos, ?UploadedFile $foto, ?UploadedFile $certificado): Paciente
    {
        $limpios = DatosPaciente::normalizar($datos);
        $existente = $paciente->exists ? $paciente : null;

        Validator::make(
            $limpios + ['foto' => $foto, 'certificado' => $certificado],
            DatosPaciente::reglas($limpios, $existente)
                + DatosPaciente::reglasArchivos($paciente->foto_ruta !== null, $limpios['tiene_discapacidad']),
            DatosPaciente::mensajes(),
            DatosPaciente::atributos(),
        )->validate();

        $disco = Storage::disk((string) config('registro.disco_archivos'));
        $nuevos = [];

        try {
            if ($foto !== null) {
                $nuevos['foto_ruta'] = config('registro.carpeta_fotos').'/'.Str::uuid().'.jpg';
                $disco->put($nuevos['foto_ruta'], $this->comprimir($foto));
            }

            if ($certificado !== null) {
                $nuevos['certificado_discapacidad_ruta'] = $disco->putFileAs(
                    (string) config('registro.carpeta_certificados'),
                    $certificado,
                    Str::uuid().'.'.$certificado->extension(),
                );
            }

            return DB::transaction(function () use ($paciente, $limpios, $nuevos) {
                $paciente->fill($limpios)->forceFill($nuevos);

                if (! $paciente->tiene_discapacidad) {
                    $paciente->certificado_discapacidad_ruta = null;
                }

                $paciente->registro_completo = DatosPaciente::estaCompleto($paciente);
                $paciente->save();

                return $paciente;
            });
        } catch (Throwable $e) {
            // Solo se borran los archivos recién subidos de un guardado que no ocurrió; nunca los anteriores.
            foreach ($nuevos as $ruta) {
                $disco->delete($ruta);
            }

            if ($e instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['numero_documento' => DatosPaciente::mensajes()['numero_documento.unique']]);
            }

            throw $e;
        }
    }

    /**
     * @throws ValidationException
     */
    private function comprimir(UploadedFile $foto): string
    {
        try {
            return CompresorFoto::comprimir((string) $foto->getRealPath());
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['foto' => 'No se pudo leer la foto. Tómela de nuevo o suba otro archivo.']);
        }
    }
}
