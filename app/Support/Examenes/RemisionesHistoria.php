<?php

namespace App\Support\Examenes;

use App\Models\Catalogos\Remision;
use App\Models\Examen;
use App\Models\RemisionExamen;
use Illuminate\Database\Eloquent\Collection;

/**
 * Remisiones de una historia (HC-F4-01): las del catálogo del tipo de examen que marca la profesional, cada una con
 * su motivo. Remitir no es obligatorio; si se remite, el motivo sí (decisión del 15 de diciembre de 2026).
 *
 * En la pantalla: [id de la remisión => ['marcada' => true, 'motivo' => '...']].
 */
final class RemisionesHistoria
{
    public const MAX_MOTIVO = 500;

    /**
     * Las activas del tipo de examen, y las que ya tenía aunque las desactiven después.
     *
     * @return Collection<int, Remision>
     */
    public static function disponibles(Examen $examen): Collection
    {
        $marcadas = $examen->remisiones()->pluck('remision_id');

        return Remision::query()
            ->where('tipo_examen_id', $examen->tipo_examen_id)
            ->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $marcadas))
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();
    }

    /** @return array<int, array{marcada: bool, motivo: string}> */
    public static function formulario(Examen $examen): array
    {
        $guardadas = $examen->remisiones()->get()->keyBy('remision_id');
        $formulario = [];

        foreach (self::disponibles($examen) as $remision) {
            $fila = $guardadas->get($remision->id);
            $formulario[$remision->id] = ['marcada' => $fila !== null, 'motivo' => (string) $fila?->motivo];
        }

        return $formulario;
    }

    /**
     * @param  array<array-key, mixed>  $elegidas
     * @return array{0: array<int, string|null>, 1: array<string, list<string>>} id => motivo, y errores ("remisiones.4")
     */
    public static function validar(array $elegidas, Examen $examen): array
    {
        $permitidas = self::disponibles($examen)->modelKeys();
        $validas = [];
        $errores = [];

        foreach ($elegidas as $id => $fila) {
            if (! is_array($fila) || ! filter_var($fila['marcada'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            if (! is_int($id) || ! in_array($id, $permitidas, true)) {
                $errores['remisiones'] = ['Alguna remisión ya no está disponible. Revise la lista.'];

                continue;
            }

            $motivo = is_string($fila['motivo'] ?? null) ? trim($fila['motivo']) : '';
            $validas[$id] = $motivo === '' ? null : $motivo;

            if (mb_strlen($motivo) > self::MAX_MOTIVO) {
                $validas[$id] = null;
                $errores["remisiones.{$id}"] = ['El motivo admite hasta '.self::MAX_MOTIVO.' caracteres.'];
            }
        }

        return [$validas, $errores];
    }

    /**
     * @param  array<int, string|null>  $validas
     * @return array<string, list<string>>
     */
    public static function faltantes(array $validas): array
    {
        $sinMotivo = array_keys(array_filter($validas, fn (?string $motivo) => $motivo === null));

        if ($sinMotivo === []) {
            return [];
        }

        return Remision::whereKey($sinMotivo)->orderBy('orden')->get()
            ->mapWithKeys(fn (Remision $r) => ["remisiones.{$r->id}" => ["Falta el motivo de la remisión a {$r->nombre}."]])
            ->all();
    }

    /**
     * Deja marcadas exactamente estas. Devuelve si cambió algo.
     *
     * @param  array<int, string|null>  $validas
     */
    public static function guardar(Examen $examen, array $validas): bool
    {
        $cambio = false;

        $examen->remisiones()->whereNotIn('remision_id', array_keys($validas))->get()->each(function (RemisionExamen $fila) use (&$cambio) {
            $fila->delete();
            $cambio = true;
        });

        foreach ($validas as $id => $motivo) {
            $fila = $examen->remisiones()->updateOrCreate(['remision_id' => $id], ['motivo' => $motivo]);
            $cambio = $cambio || $fila->wasRecentlyCreated || $fila->wasChanged();
        }

        return $cambio;
    }
}
