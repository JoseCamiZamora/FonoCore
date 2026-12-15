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
 * Las del catálogo con pide_destino («Otra») piden además a quién, que sale en el certificado; el motivo, nunca.
 *
 * En la pantalla: [id de la remisión => ['marcada' => true, 'destino' => '', 'motivo' => '...']].
 *
 * @phpstan-type Fila array{destino: string|null, motivo: string|null}
 */
final class RemisionesHistoria
{
    public const MAX_MOTIVO = 500;

    public const MAX_DESTINO = 150;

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

    /** @return array<int, array{marcada: bool, destino: string, motivo: string}> */
    public static function formulario(Examen $examen): array
    {
        $guardadas = $examen->remisiones()->get()->keyBy('remision_id');
        $formulario = [];

        foreach (self::disponibles($examen) as $remision) {
            $fila = $guardadas->get($remision->id);
            $formulario[$remision->id] = ['marcada' => $fila !== null, 'destino' => (string) $fila?->destino, 'motivo' => (string) $fila?->motivo];
        }

        return $formulario;
    }

    /**
     * @param  array<array-key, mixed>  $elegidas
     * @return array{0: array<int, Fila>, 1: array<string, list<string>>} Por id, y errores ("remisiones.4", "remisiones.4.destino")
     */
    public static function validar(array $elegidas, Examen $examen): array
    {
        $permitidas = self::disponibles($examen)->keyBy('id');
        $validas = [];
        $errores = [];

        foreach ($elegidas as $id => $fila) {
            if (! is_array($fila) || ! filter_var($fila['marcada'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $remision = is_int($id) ? $permitidas->get($id) : null;

            if ($remision === null) {
                $errores['remisiones'] = ['Alguna remisión ya no está disponible. Revise la lista.'];

                continue;
            }

            $textos = array_map(
                fn (string $campo) => is_string($fila[$campo] ?? null) && trim($fila[$campo]) !== '' ? trim($fila[$campo]) : null,
                ['destino' => 'destino', 'motivo' => 'motivo'],
            );
            $textos['destino'] = $remision->pide_destino ? $textos['destino'] : null;

            if (mb_strlen((string) $textos['motivo']) > self::MAX_MOTIVO) {
                $textos['motivo'] = null;
                $errores["remisiones.{$remision->id}"] = ['El motivo admite hasta '.self::MAX_MOTIVO.' caracteres.'];
            }

            if (mb_strlen((string) $textos['destino']) > self::MAX_DESTINO) {
                $textos['destino'] = null;
                $errores["remisiones.{$remision->id}.destino"] = ['Escriba a quién remite en menos de '.self::MAX_DESTINO.' caracteres.'];
            }

            $validas[$remision->id] = $textos;
        }

        return [$validas, $errores];
    }

    /**
     * @param  array<int, Fila>  $validas
     * @return array<string, list<string>>
     */
    public static function faltantes(array $validas): array
    {
        $faltan = [];

        foreach ($validas === [] ? [] : Remision::whereKey(array_keys($validas))->orderBy('orden')->get() as $remision) {
            if ($remision->pide_destino && $validas[$remision->id]['destino'] === null) {
                $faltan["remisiones.{$remision->id}.destino"] = ["Falta escribir a quién remite en «{$remision->nombre}»."];
            }

            if ($validas[$remision->id]['motivo'] === null) {
                $faltan["remisiones.{$remision->id}"] = ["Falta el motivo de la remisión a {$remision->nombre}."];
            }
        }

        return $faltan;
    }

    /**
     * Deja marcadas exactamente estas. Devuelve si cambió algo.
     *
     * @param  array<int, Fila>  $validas
     */
    public static function guardar(Examen $examen, array $validas): bool
    {
        $cambio = false;

        $examen->remisiones()->whereNotIn('remision_id', array_keys($validas))->get()->each(function (RemisionExamen $fila) use (&$cambio) {
            $fila->delete();
            $cambio = true;
        });

        foreach ($validas as $id => $textos) {
            $fila = $examen->remisiones()->updateOrCreate(['remision_id' => $id], $textos);
            $cambio = $cambio || $fila->wasRecentlyCreated || $fila->wasChanged();
        }

        return $cambio;
    }
}
