<?php

namespace App\Exports\Hojas;

use App\Support\Pacientes\ColumnasImportacion;
use App\Support\Pacientes\ListasImportacion;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Hoja «Listas» de la plantilla: una columna por lista con sus valores válidos. La hoja «Pacientes» la usa
 * para sus listas desplegables.
 */
class HojaListas implements FromArray, WithTitle
{
    /** @var array<string, list<string>>|null lista => valores */
    private ?array $valores = null;

    public function title(): string
    {
        return 'Listas';
    }

    /**
     * @return array<string, list<string>>
     */
    public function valores(): array
    {
        if ($this->valores === null) {
            $this->valores = [];
            foreach (ColumnasImportacion::COLUMNAS as $columna) {
                if ($columna['lista'] !== null) {
                    $this->valores[$columna['lista']] = ListasImportacion::nombres($columna['lista']);
                }
            }
        }

        return $this->valores;
    }

    /**
     * Rango de la lista en esta hoja, para la validación de datos (por ejemplo Listas!$C$2:$C$40).
     */
    public function rango(string $lista): string
    {
        $posicion = array_search($lista, array_keys($this->valores()), true);
        $columna = chr(ord('A') + (int) $posicion);
        $ultima = max(2, count($this->valores()[$lista]) + 1);

        return "Listas!\${$columna}\$2:\${$columna}\${$ultima}";
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        $valores = $this->valores();
        $filas = [array_map(fn (string $lista) => match ($lista) {
            'tipos_documento' => 'Tipo de documento',
            'sexos' => 'Sexo biológico',
            'paises' => 'Nacionalidad',
            'zonas' => 'Zona',
            'eps' => 'EPS',
            'arl' => 'ARL',
            'afp' => 'AFP',
            default => $lista,
        }, array_keys($valores))];

        $alto = max(array_map('count', $valores) ?: [0]);
        for ($i = 0; $i < $alto; $i++) {
            $filas[] = array_map(fn (array $lista) => $lista[$i] ?? '', array_values($valores));
        }

        return $filas;
    }
}
