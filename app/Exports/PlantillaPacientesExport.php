<?php

namespace App\Exports;

use App\Exports\Hojas\HojaInstrucciones;
use App\Exports\Hojas\HojaListas;
use App\Exports\Hojas\HojaPacientes;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Plantilla de Excel para importar pacientes (HC-F1-07): hoja «Pacientes» con los encabezados y listas
 * desplegables, hoja «Instrucciones» y hoja «Listas» con los valores válidos. Se genera al descargarla, así las
 * listas siempre traen los catálogos activos del momento.
 */
class PlantillaPacientesExport implements Export, WithMultipleSheets
{
    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        $listas = new HojaListas;

        return [new HojaPacientes($listas), new HojaInstrucciones, $listas];
    }
}
