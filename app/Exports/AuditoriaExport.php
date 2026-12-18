<?php

namespace App\Exports;

use App\Support\Auditoria\FilasAuditoria;
use App\Support\Auditoria\FiltroAuditoria;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * Auditoría en Excel (HC-F5-06), con lo mismo que muestra la pantalla: lo reservado sale como «Reservado». Un renglón
 * por campo cambiado. Todo va como texto, para que nada se ejecute como fórmula.
 */
class AuditoriaExport extends StringValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithHeadings
{
    /** Para que el archivo no crezca sin control: con más, se pide acotar los filtros. */
    public const MAXIMO = 20000;

    public function __construct(private FiltroAuditoria $filtro) {}

    /** @return list<list<string>> */
    public function array(): array
    {
        $renglones = [];

        $this->filtro->consulta()->limit(self::MAXIMO)->get()->chunk(500)->each(function ($bloque) use (&$renglones) {
            foreach (FilasAuditoria::de($bloque) as $fila) {
                $base = [$fila['fecha']->format('d/m/Y H:i:s'), $fila['quien'], $fila['accion'], $fila['en_que'], $fila['referencia'], $fila['equipo'], $fila['ip']];

                foreach ($fila['campos'] ?: [['campo' => '', 'antes' => '', 'despues' => '']] as $campo) {
                    $renglones[] = [...$base, $campo['campo'], $campo['antes'], $campo['despues']];
                }
            }
        });

        return $renglones;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Fecha y hora', 'Quién', 'Qué hizo', 'En qué', 'Referencia', 'Equipo', 'IP', 'Campo', 'Antes', 'Después'];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return ['A' => 20, 'B' => 26, 'C' => 14, 'D' => 28, 'E' => 34, 'F' => 22, 'G' => 16, 'H' => 24, 'I' => 30, 'J' => 30];
    }
}
