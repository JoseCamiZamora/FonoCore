<?php

namespace App\Actions\Admin\Profesionales;

use App\Enums\Permiso;
use App\Models\Profesional;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Crea o actualiza los datos profesionales de una usuaria que diligencia la HC (HC-F1-03).
 * La firma se guarda en disco privado con su SHA-256; la anterior no se borra (pudo firmar
 * historias ya cerradas). La primera vez la firma es obligatoria.
 */
class GuardarProfesional
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(User $usuario, array $datos, ?UploadedFile $firma = null): Profesional
    {
        $profesional = Profesional::where('usuario_id', $usuario->id)->first()
            ?? (new Profesional)->forceFill(['usuario_id' => $usuario->id]);

        $limpios = [
            'registro_profesional' => trim((string) ($datos['registro_profesional'] ?? '')),
            'especialidad' => trim((string) ($datos['especialidad'] ?? '')),
            'firma' => $firma,
        ];

        $formatos = implode(',', (array) config('profesionales.firma_formatos'));
        $validador = Validator::make($limpios, [
            'registro_profesional' => ['required', 'string', 'max:50'],
            'especialidad' => ['required', 'string', 'max:100'],
            'firma' => [$profesional->firma_ruta ? 'nullable' : 'required', 'image', "mimes:{$formatos}", 'max:'.(int) config('profesionales.firma_max_kb')],
        ], [
            'firma.required' => 'Suba la imagen de la firma.',
        ], [
            'registro_profesional' => 'registro profesional',
            'especialidad' => 'especialidad',
            'firma' => 'firma',
        ]);

        $validador->after(function ($validador) use ($usuario) {
            if (! $usuario->hasPermissionTo(Permiso::DiligenciarHistoriaClinica->value)) {
                $validador->errors()->add('usuario', 'El usuario no tiene un rol que diligencie historias clínicas.');
            }
        });

        $validador->validate();

        return DB::transaction(function () use ($profesional, $limpios, $firma) {
            $profesional->fill([
                'registro_profesional' => $limpios['registro_profesional'],
                'especialidad' => $limpios['especialidad'],
            ]);

            if ($firma !== null) {
                $disco = (string) config('profesionales.disco_firmas');
                $carpeta = config('profesionales.carpeta_firmas').'/'.$profesional->usuario_id;
                $ruta = Storage::disk($disco)->putFileAs($carpeta, $firma, Str::uuid().'.'.$firma->extension());

                $profesional->forceFill([
                    'firma_ruta' => $ruta,
                    'firma_sha256' => hash_file('sha256', $firma->getRealPath()),
                ]);
            }

            $profesional->save();

            return $profesional;
        });
    }
}
