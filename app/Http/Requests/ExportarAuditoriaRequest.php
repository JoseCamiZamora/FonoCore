<?php

namespace App\Http\Requests;

use App\Support\Auditoria\FiltroAuditoria;
use Illuminate\Foundation\Http\FormRequest;
use OwenIt\Auditing\Models\Audit;

/** Filtros del Excel de la auditoría (HC-F5-06): los mismos permisos y reglas que la pantalla. */
class ExportarAuditoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Audit::class) === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return FiltroAuditoria::reglas();
    }

    public function filtro(): FiltroAuditoria
    {
        return FiltroAuditoria::desde($this->validated());
    }
}
