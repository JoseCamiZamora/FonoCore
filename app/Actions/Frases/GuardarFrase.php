<?php

namespace App\Actions\Frases;

use App\Models\FraseGuardada;
use App\Models\Profesional;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Guarda una frase de una profesional para un campo (HC-F5-08). */
class GuardarFrase
{
    /** @throws ValidationException En "frase" */
    public function __invoke(Profesional $profesional, string $campo, string $texto): FraseGuardada
    {
        $texto = trim($texto);

        return DB::transaction(function () use ($profesional, $campo, $texto) {
            // Bloquear a la profesional evita pasar el tope o repetir la frase con dos clics seguidos.
            Profesional::whereKey($profesional->id)->lockForUpdate()->firstOrFail();
            $suyas = FraseGuardada::where('profesional_id', $profesional->id)->where('campo', $campo);

            $error = match (true) {
                $texto === '' => 'Escriba primero el texto en el campo.',
                mb_strlen($texto) > FraseGuardada::MAX_TEXTO => 'Una frase admite hasta '.FraseGuardada::MAX_TEXTO.' caracteres.',
                (clone $suyas)->where('texto', $texto)->exists() => 'Ya tiene esa frase guardada.',
                (clone $suyas)->count() >= FraseGuardada::MAX_POR_CAMPO => 'Ya tiene '.FraseGuardada::MAX_POR_CAMPO.' frases en este campo. Elimine una para guardar otra.',
                default => null,
            };

            if ($error !== null) {
                throw ValidationException::withMessages(['frase' => $error]);
            }

            $frase = new FraseGuardada(['campo' => $campo, 'texto' => $texto]);
            $frase->profesional()->associate($profesional);
            $frase->save();

            return $frase;
        });
    }
}
