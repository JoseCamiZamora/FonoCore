<?php

namespace App\Exports\Hojas;

use App\Support\Pacientes\ColumnasImportacion;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Hoja «Pacientes» de la plantilla: una fila de encabezados (con * las obligatorias), listas desplegables en
 * las columnas con lista y formato de texto en documento, ciudad y teléfonos para que Excel no quite ceros.
 */
class HojaPacientes implements FromArray, WithEvents, WithTitle
{
    public function __construct(private HojaListas $listas) {}

    public function title(): string
    {
        return 'Pacientes';
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return [array_map(fn (array $columna) => ColumnasImportacion::encabezado($columna), ColumnasImportacion::COLUMNAS)];
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $evento) {
                $hoja = $evento->getSheet()->getDelegate();
                $ultimaFila = (int) config('registro.importacion_max_filas') + 1;
                $comoTexto = ['numero_documento', 'municipio_id', 'telefono', 'telefono_secundario'];

                $hoja->freezePane('A2');
                $hoja->getStyle('1:1')->getFont()->setBold(true);

                foreach (ColumnasImportacion::COLUMNAS as $posicion => $columna) {
                    $letra = Coordinate::stringFromColumnIndex($posicion + 1);
                    $hoja->getColumnDimension($letra)->setWidth(max(14, mb_strlen($columna['encabezado']) + 4));

                    if (in_array($columna['campo'], $comoTexto, true)) {
                        $hoja->getStyle("{$letra}2:{$letra}{$ultimaFila}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                    }

                    if ($columna['lista'] === null) {
                        continue;
                    }

                    $validacion = new DataValidation;
                    $validacion->setType(DataValidation::TYPE_LIST)
                        ->setErrorStyle(DataValidation::STYLE_STOP)
                        ->setAllowBlank(true)
                        ->setShowDropDown(true)
                        ->setShowErrorMessage(true)
                        ->setErrorTitle('Valor no válido')
                        ->setError('Elija un valor de la lista.')
                        ->setFormula1($this->listas->rango($columna['lista']));
                    $hoja->setDataValidation("{$letra}2:{$letra}{$ultimaFila}", $validacion);
                }
            },
        ];
    }
}
