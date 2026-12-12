<?php

namespace App\Exports\Hojas;

use App\Support\Pacientes\ColumnasImportacion;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Hoja «Instrucciones» de la plantilla: cómo llenarla y qué pide cada columna.
 */
class HojaInstrucciones implements FromArray, WithColumnWidths, WithTitle
{
    public function title(): string
    {
        return 'Instrucciones';
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        $filas = [
            ['Importación de pacientes a FonoCore'],
            ['1. Llene una fila por empleado en la hoja «Pacientes». No cambie ni borre los encabezados.'],
            ['2. Las columnas con * son obligatorias. Lo demás se puede dejar vacío y se completa en la sede.'],
            ['3. En las columnas con lista, elija el valor de la lista desplegable (están en la hoja «Listas»).'],
            ['4. Todos los empleados del archivo quedan con la empresa que elija al importar.'],
            ['5. Si un documento ya está registrado, no se duplica: solo se llenan los datos que le falten.'],
            ['6. Máximo '.config('registro.importacion_max_filas').' filas por archivo.'],
            [''],
            ['Columna', 'Obligatoria', 'Qué escribir'],
        ];

        foreach (ColumnasImportacion::COLUMNAS as $columna) {
            $filas[] = [$columna['encabezado'], $columna['obligatoria'] ? 'Sí' : 'No', $columna['ayuda']];
        }

        return $filas;
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 34, 'B' => 12, 'C' => 90];
    }
}
