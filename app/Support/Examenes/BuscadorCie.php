<?php

namespace App\Support\Examenes;

use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Búsqueda de diagnósticos para la historia (HC-F3-04; plan §6, riesgo "Búsqueda de diagnósticos"). Solo códigos
 * activos. Ordena primero el código exacto, luego los códigos que empiezan así, luego los títulos que tienen todas
 * las palabras como palabra completa, y al final los que las tienen como fragmento ("ruido" antes que "obstruido").
 * Sin tildes ni mayúsculas.
 */
final class BuscadorCie
{
    public const MINIMO = 2;

    /**
     * @param  class-string<Cie10|Cie11>  $modelo
     * @return Collection<int, Cie10>|Collection<int, Cie11>
     */
    public static function buscar(string $modelo, string $texto, int $limite = 8): Collection
    {
        $texto = trim($texto);
        $palabras = array_values(array_filter(array_map(
            fn (string $p) => (string) preg_replace('/[^\p{L}\p{N}]/u', '', $p),
            preg_split('/\s+/u', mb_strtolower($texto)) ?: [],
        ), fn (string $p) => $p !== ''));

        if (mb_strlen($texto) < self::MINIMO || $palabras === []) {
            return new Collection;
        }

        // La CIE-10 se guarda sin punto (H833) y se suele escribir con él (H83.3); la CIE-11 lo lleva (AB30.0).
        if ($modelo === Cie10::class) {
            $consulta = Cie10::query();
            self::filtrar($consulta, str_replace('.', '', $texto), $palabras);

            return $consulta->limit($limite)->get();
        }

        $consulta = Cie11::query();
        self::filtrar($consulta, $texto, $palabras);

        return $consulta->limit($limite)->get();
    }

    /**
     * @param  Builder<Cie10>|Builder<Cie11>  $consulta
     * @param  list<string>  $palabras
     */
    private static function filtrar(Builder $consulta, string $texto, array $palabras): void
    {
        $codigo = mb_strtoupper(str_replace(' ', '', $texto));
        $prefijo = addcslashes($codigo, '\\%_').'%';
        $completas = implode(' AND ', array_fill(0, count($palabras), "f_unaccent(lower(nombre)) ~ ('\\m' || f_unaccent(?) || '\\M')"));

        $consulta->where('activo', true)
            ->where(function ($q) use ($prefijo, $palabras) {
                $q->where('codigo', 'like', $prefijo)
                    ->orWhere(function ($q) use ($palabras) {
                        foreach ($palabras as $palabra) {
                            $q->whereRaw('f_unaccent(lower(nombre)) like f_unaccent(?)', ['%'.$palabra.'%']);
                        }
                    });
            })
            ->orderByRaw("CASE WHEN codigo = ? THEN 0 WHEN codigo LIKE ? THEN 1 WHEN {$completas} THEN 2 ELSE 3 END", [$codigo, $prefijo, ...$palabras])
            ->orderByRaw('length(nombre)')
            ->orderBy('codigo');
    }
}
