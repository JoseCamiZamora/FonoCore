<?php

namespace App\Exports;

use App\Models\ImportacionPacientes;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * Reporte de las filas rechazadas de una importación (HC-F1-07): fila, documento y motivos.
 */
class RechazosImportacionExport implements FromArray, WithColumnWidths, WithHeadings
{
    public function __construct(private ImportacionPacientes $importacion) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Fila', 'Documento', 'Motivos'];
    }

    /**
     * @return list<list<int|string>>
     */
    public function array(): array
    {
        return array_map(
            fn (array $rechazo) => [$rechazo['fila'], $rechazo['documento'], implode(' ', $rechazo['motivos'])],
            $this->importacion->rechazos,
        );
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 8, 'B' => 24, 'C' => 100];
    }
}
