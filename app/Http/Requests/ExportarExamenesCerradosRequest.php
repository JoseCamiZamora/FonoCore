<?php

namespace App\Http\Requests;

use App\Models\Cita;
use App\Models\Examen;
use App\Support\Reportes\FiltroExamenesCerrados;
use Illuminate\Foundation\Http\FormRequest;

/** Filtros del Excel de exámenes cerrados (HC-F5-02): los mismos permisos y reglas que la pantalla. */
class ExportarExamenesCerradosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Cita::class) === true && $this->user()->can('viewAny', Examen::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return FiltroExamenesCerrados::reglas();
    }

    public function filtro(): FiltroExamenesCerrados
    {
        return FiltroExamenesCerrados::desde($this->validated());
    }
}
