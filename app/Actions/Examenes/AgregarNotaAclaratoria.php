<?php

namespace App\Actions\Examenes;

use App\Domain\Plantillas\ResultadoCertificado;
use App\Enums\EstadoExamen;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Models\Examen;
use App\Models\NotaAclaratoria;
use App\Models\User;
use App\Support\Documentos\ContenidoCertificado;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Agrega una nota aclaratoria a una historia cerrada (HC-F3-01; CLAUDE.md, regla 1). La historia no cambia: la
 * nota queda aparte, con quién la escribió, cuándo y por qué, y genera una versión nueva del PDF (HC-F5-01).
 *
 * Con $certificado, además corrige lo que ve la empresa (HC-F5-02): el resultado y las restricciones como deben quedar.
 */
class AgregarNotaAclaratoria
{
    public const MAX_RESTRICCIONES = 600;

    /**
     * @param  array{resultado?: string|null, restricciones?: string|null}|null  $certificado  Null si la nota no lo corrige
     *
     * @throws ValidationException
     */
    public function __invoke(Examen $examen, User $autor, ?string $motivo, ?string $texto, ?array $certificado = null): NotaAclaratoria
    {
        $restricciones = trim((string) ($certificado['restricciones'] ?? ''));
        $datos = Validator::make(
            ['motivo' => trim((string) $motivo), 'texto' => trim((string) $texto)] + ($certificado === null ? [] : [
                'certificado_resultado' => $certificado['resultado'] ?? null,
                'certificado_restricciones' => $restricciones === '' ? null : $restricciones,
            ]),
            ['motivo' => ['required', 'string', 'max:200'], 'texto' => ['required', 'string', 'max:4000']] + ($certificado === null ? [] : [
                'certificado_resultado' => ['required', Rule::enum(ResultadoCertificado::class)],
                'certificado_restricciones' => ['nullable', 'string', 'max:'.self::MAX_RESTRICCIONES],
            ]),
            ['motivo.required' => 'Escriba el motivo.', 'texto.required' => 'Escriba la nota.', 'certificado_resultado.required' => 'Elija el resultado que debe ver la empresa.'],
            ['motivo' => 'motivo', 'texto' => 'nota', 'certificado_resultado' => 'resultado', 'certificado_restricciones' => 'restricciones'],
        )->validate();

        if ($examen->refresh()->estado !== EstadoExamen::Cerrado) {
            throw ValidationException::withMessages(['texto' => 'Solo se agregan notas a una historia cerrada.']);
        }

        if ($certificado !== null && ! ContenidoCertificado::disponible($examen)) {
            throw ValidationException::withMessages(['certificado_resultado' => 'Esta historia no tiene certificado para corregir.']);
        }

        $nota = new NotaAclaratoria($datos);
        $nota->examen()->associate($examen);
        $nota->usuario()->associate($autor);
        $nota->save();

        GenerarDocumentosExamenJob::dispatch($examen);

        return $nota;
    }
}
