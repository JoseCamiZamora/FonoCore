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

    /**
     * Renglones como máximo (uno por campo cambiado: una acción sobre una historia trae decenas). Cuenta lo que se
     * escribe, no las acciones: con volumen, una semana de auditoría pasaba de 512 MB de memoria.
     */
    public const MAXIMO_RENGLONES = 20000;

    public function __construct(private FiltroAuditoria $filtro) {}

    /**
     * @return list<list<string>>
     *
     * @throws ExportacionDemasiadoGrande
     */
    public function array(): array
    {
        $renglones = [];

        $this->filtro->consulta()->limit(self::MAXIMO)->get()->chunk(500)->each(function ($bloque) use (&$renglones) {
            foreach (FilasAuditoria::de($bloque) as $fila) {
                $base = [$fila['fecha']->format('d/m/Y H:i:s'), $fila['quien'], $fila['accion'], $fila['en_que'], $fila['referencia'], $fila['equipo'], $fila['ip']];

                foreach ($fila['campos'] ?: [['campo' => '', 'antes' => '', 'despues' => '']] as $campo) {
                    $renglones[] = [...$base, $campo['campo'], $campo['antes'], $campo['despues']];
                }

                if (count($renglones) > self::MAXIMO_RENGLONES) {
                    throw new ExportacionDemasiadoGrande(self::MAXIMO_RENGLONES);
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
