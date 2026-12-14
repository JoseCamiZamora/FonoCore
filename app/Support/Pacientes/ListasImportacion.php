<?php

namespace App\Support\Pacientes;

use App\Enums\Zona;
use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\Catalogo;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\Municipio;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoDocumento;
use InvalidArgumentException;

/**
 * Valores válidos de las columnas con lista del Excel de importación (HC-F1-07): los nombres que muestra la
 * plantilla y la conversión de lo escrito en cada celda al registro del sistema.
 *
 * Se acepta el nombre (sin importar tildes ni mayúsculas) o el código del catálogo. Solo opciones activas,
 * igual que en el formulario. Las listas se cargan una vez por importación.
 */
final class ListasImportacion
{
    /** @var array<string, array<string, int|string>> lista => [clave normalizada => id o valor] */
    private array $indices = [];

    /**
     * Nombres que ofrece la plantilla en cada lista desplegable.
     *
     * @return list<string>
     */
    public static function nombres(string $lista): array
    {
        if ($lista === 'zonas') {
            return array_map(fn (Zona $zona) => $zona->etiqueta(), Zona::cases());
        }

        return array_map(fn (Catalogo $opcion) => $opcion->nombre, self::opciones($lista));
    }

    /**
     * El id (o el valor, para la zona) que corresponde a lo escrito, o null si no existe.
     */
    public function buscar(string $lista, string $texto): int|string|null
    {
        $texto = trim($texto);

        if ($lista === 'municipios') {
            return $this->municipio($texto);
        }

        $indice = $this->indices[$lista] ??= $this->indice($lista);

        return $indice[self::clave($texto)] ?? null;
    }

    /**
     * Ciudad por código DIVIPOLA de 5 dígitos. Excel suele quitar el cero inicial (05001 → 5001): se repone.
     */
    private function municipio(string $texto): ?int
    {
        $codigo = preg_replace('/\.0+$/', '', $texto) ?? $texto;

        if (preg_match('/^[0-9]{4,5}$/', $codigo) !== 1) {
            return null;
        }

        $id = Municipio::activos()->where('codigo', str_pad($codigo, 5, '0', STR_PAD_LEFT))->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array<string, int|string>
     */
    private function indice(string $lista): array
    {
        if ($lista === 'zonas') {
            $indice = [];
            foreach (Zona::cases() as $zona) {
                $indice[self::clave($zona->etiqueta())] = $zona->value;
                $indice[self::clave($zona->value)] = $zona->value;
            }

            return $indice;
        }

        $indice = [];
        foreach (self::opciones($lista) as $opcion) {
            $indice[self::clave($opcion->codigo)] = $opcion->id;
            $indice[self::clave($opcion->nombre)] = $opcion->id;
        }

        return $indice;
    }

    /**
     * Opciones activas de la lista, ordenadas por nombre.
     *
     * @return list<Catalogo>
     */
    private static function opciones(string $lista): array
    {
        $consulta = match ($lista) {
            'tipos_documento' => TipoDocumento::paraPacientes(),
            'sexos' => Sexo::activos(),
            'paises' => Pais::activos(),
            'eps' => Eps::activos(),
            'arl' => Arl::activos(),
            'afp' => Afp::activos(),
            default => throw new InvalidArgumentException("Lista de importación desconocida: {$lista}"),
        };

        return array_values($consulta->orderBy('nombre')->get(['id', 'codigo', 'nombre'])->all());
    }

    /** Clave de comparación: sin tildes, en minúsculas y con un solo espacio. */
    public static function clave(string $texto): string
    {
        $texto = strtr(mb_strtolower(trim($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return (string) preg_replace('/\s+/u', ' ', $texto);
    }
}
