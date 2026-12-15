<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;

/**
 * Lectura en crudo del Excel de importación de pacientes (HC-F1-07): Excel::toArray() devuelve cada hoja como
 * una lista de filas. Los encabezados, la validación y el guardado los hace ProcesarImportacionPacientes.
 */
class LecturaPacientes implements Import, WithCalculatedFormulas {}
