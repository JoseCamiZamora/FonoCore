<?php

namespace App\Support\Examenes;

use App\Models\EquivalenciaCie;
use App\Models\Examen;

/**
 * Equivalencias CIE-10 → CIE-11 propias (HC-F3-04; decisión del 14 de diciembre de 2026). Al cerrar, cada par que
 * eligió la profesional y que todavía no tenía equivalencia queda guardado como "aprendida". Una que ya existe no
 * se cambia sola: si hay que corregirla, la corrige el Super admin en /admin/equivalencias-cie.
 *
 * @phpstan-import-type Fila from DiagnosticosHistoria
 */
final class EquivalenciasCie
{
    /** @param  array<int, Fila>  $diagnosticos */
    public static function aprender(Examen $examen, array $diagnosticos): void
    {
        foreach ($diagnosticos as $fila) {
            if ($fila['cie10_id'] === null || $fila['cie11_id'] === null || EquivalenciaCie::where('cie10_id', $fila['cie10_id'])->exists()) {
                continue;
            }

            $equivalencia = new EquivalenciaCie(['cie10_id' => $fila['cie10_id'], 'cie11_id' => $fila['cie11_id']]);
            $equivalencia->forceFill(['origen' => EquivalenciaCie::APRENDIDA, 'usuario_id' => $examen->profesional?->usuario_id])->save();
        }
    }
}
