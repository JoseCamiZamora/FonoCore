<?php

namespace App\Actions\Pacientes;

use App\Jobs\ProcesarImportacionPacientesJob;
use App\Models\ImportacionPacientes;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Recibe un Excel de empleados para una empresa y deja su importación en cola (HC-F1-07).
 *
 * Valida el archivo (.xlsx, tamaño) y que la empresa esté activa, lo guarda en el disco privado y registra la
 * importación. ProcesarImportacionPacientes la procesa después y borra el archivo.
 */
class ImportarPacientes
{
    /**
     * @throws ValidationException
     */
    public function __invoke(?UploadedFile $archivo, mixed $empresaId, User $usuario): ImportacionPacientes
    {
        Validator::make(
            ['archivo' => $archivo, 'empresa_id' => $empresaId],
            [
                'empresa_id' => ['required', 'integer', Rule::exists('empresas', 'id')->where('activo', true)],
                'archivo' => ['required', 'file', 'mimes:xlsx', 'max:'.(int) config('registro.importacion_max_kb')],
            ],
            [
                'empresa_id.required' => 'Elija la empresa de los empleados.',
                'empresa_id.exists' => 'Elija una empresa activa.',
                'archivo.required' => 'Suba el archivo de Excel.',
                'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx). Use la plantilla de FonoCore.',
            ],
            ['archivo' => 'archivo', 'empresa_id' => 'empresa'],
        )->validate();

        if (! $archivo instanceof UploadedFile) {
            throw ValidationException::withMessages(['archivo' => 'Suba el archivo de Excel.']);
        }

        $ruta = Storage::disk((string) config('registro.disco_archivos'))
            ->putFileAs((string) config('registro.carpeta_importaciones'), $archivo, Str::uuid().'.xlsx');

        $importacion = ImportacionPacientes::create([
            'empresa_id' => (int) $empresaId,
            'usuario_id' => $usuario->id,
            'nombre_archivo' => Str::limit($archivo->getClientOriginalName(), 250, ''),
            'ruta_archivo' => $ruta,
        ]);

        ProcesarImportacionPacientesJob::dispatch($importacion);

        return $importacion;
    }
}
