<?php

namespace App\Exports;

use App\Models\Examen;
use App\Support\Reportes\FiltroExamenesCerrados;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * Exámenes cerrados en Excel (HC-F5-02), sin resultados ni contenido clínico. Todo va como texto: los documentos y las
 * órdenes conservan sus ceros, y un nombre que empiece por "=" no se ejecuta como fórmula.
 *
 * @implements WithMapping<Examen>
 */
class ExamenesCerradosExport extends StringValueBinder implements FromQuery, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithMapping
{
    public function __construct(private FiltroExamenesCerrados $filtro) {}

    /** @return Builder<Examen> */
    public function query(): Builder
    {
        return $this->filtro->consulta();
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Fecha de cierre', 'Orden', 'Tipo de documento', 'Documento', 'Trabajador', 'Convenio', 'NIT del convenio', 'Empresa usuaria', 'Examen', 'Tipo de evaluación', 'Profesional'];
    }

    /**
     * @param  Examen  $row
     * @return list<string>
     */
    public function map($row): array
    {
        $orden = $row->orden;

        return [
            (string) $row->cerrado_en?->timezone(config('app.timezone'))->format('d/m/Y'),
            $orden->numero,
            $orden->paciente->tipoDocumento->codigo,
            $orden->paciente->numero_documento,
            $orden->paciente->nombre_completo,
            $orden->empresaConvenio->razon_social ?? 'Independiente',
            (string) $orden->empresaConvenio?->nit,
            (string) $orden->empresaUsuaria?->razon_social,
            $row->tipoExamen->nombre,
            $orden->tipoEvaluacion->nombre,
            (string) $row->profesional?->usuario->name,
        ];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return ['A' => 16, 'B' => 12, 'C' => 18, 'D' => 18, 'E' => 34, 'F' => 34, 'G' => 18, 'H' => 34, 'I' => 34, 'J' => 22, 'K' => 28];
    }
}
