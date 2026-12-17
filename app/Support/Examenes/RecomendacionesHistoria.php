<?php

namespace App\Support\Examenes;

use App\Models\Catalogos\Recomendacion;
use App\Models\Examen;
use App\Models\RecomendacionExamen;
use Illuminate\Database\Eloquent\Collection;

/**
 * Recomendaciones de una historia (HC-F3-04): las del catálogo del tipo de examen que marca la profesional. No son
 * obligatorias para cerrar (decisión del 14 de diciembre de 2026). Salen en el certificado de la empresa (F5).
 */
final class RecomendacionesHistoria
{
    /**
     * Las que se pueden marcar: las activas del tipo de examen, y las que ya tenía aunque las desactiven después.
     *
     * @return Collection<int, Recomendacion>
     */
    public static function disponibles(Examen $examen): Collection
    {
        $marcadas = $examen->recomendaciones()->pluck('recomendacion_id');

        return Recomendacion::query()
            ->where('tipo_examen_id', $examen->tipo_examen_id)
            ->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $marcadas))
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();
    }

    /** @return list<string> */
    public static function formulario(Examen $examen): array
    {
        return $examen->recomendaciones()->pluck('recomendacion_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * @param  array<array-key, mixed>  $elegidas
     * @return array{0: list<int>, 1: array<string, list<string>>}
     */
    public static function validar(array $elegidas, Examen $examen): array
    {
        $permitidas = self::disponibles($examen)->modelKeys();
        $pedidas = array_filter($elegidas, fn ($v) => $v !== '' && $v !== null);
        $validas = array_values(array_filter($permitidas, fn (int $id) => in_array((string) $id, array_map('strval', $pedidas), true)));
        $sobran = count(array_unique(array_map('strval', $pedidas))) !== count($validas);

        return [$validas, $sobran ? ['recomendaciones' => ['Alguna recomendación ya no está disponible. Revise la lista.']] : []];
    }

    /**
     * Deja marcadas exactamente estas. Devuelve si cambió algo.
     *
     * @param  list<int>  $ids
     */
    public static function guardar(Examen $examen, array $ids): bool
    {
        $actuales = $examen->recomendaciones()->get()->keyBy('recomendacion_id');
        $cambio = false;

        foreach ($ids as $id) {
            if (! $actuales->has($id)) {
                $examen->recomendaciones()->create(['recomendacion_id' => $id]);
                $cambio = true;
            }
        }

        // No usar except(): en una colección de modelos compara el id de la fila, no el de la recomendación.
        $actuales->whereNotIn('recomendacion_id', $ids)->each(function (RecomendacionExamen $fila) use (&$cambio) {
            $fila->delete();
            $cambio = true;
        });

        return $cambio;
    }
}
