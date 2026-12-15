<?php

namespace App\Actions\Examenes;

use App\Enums\EstadoExamen;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Models\Examen;
use App\Models\NotaAclaratoria;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Agrega una nota aclaratoria a una historia cerrada (HC-F3-01; CLAUDE.md, regla 1). La historia no cambia: la
 * nota queda aparte, con quién la escribió, cuándo y por qué, y genera una versión nueva del PDF (HC-F5-01).
 */
class AgregarNotaAclaratoria
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Examen $examen, User $autor, ?string $motivo, ?string $texto): NotaAclaratoria
    {
        $datos = Validator::make(
            ['motivo' => trim((string) $motivo), 'texto' => trim((string) $texto)],
            ['motivo' => ['required', 'string', 'max:200'], 'texto' => ['required', 'string', 'max:4000']],
            ['motivo.required' => 'Escriba el motivo.', 'texto.required' => 'Escriba la nota.'],
            ['motivo' => 'motivo', 'texto' => 'nota'],
        )->validate();

        if ($examen->refresh()->estado !== EstadoExamen::Cerrado) {
            throw ValidationException::withMessages(['texto' => 'Solo se agregan notas a una historia cerrada.']);
        }

        $nota = new NotaAclaratoria($datos);
        $nota->examen()->associate($examen);
        $nota->usuario()->associate($autor);
        $nota->save();

        GenerarDocumentosExamenJob::dispatch($examen);

        return $nota;
    }
}
