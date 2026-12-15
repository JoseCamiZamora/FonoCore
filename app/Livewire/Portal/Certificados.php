<?php

namespace App\Livewire\Portal;

use App\Models\DocumentoExamen;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Coleccion;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Portal de empresa (HC-F5-02; maqueta aprobada el 15 de diciembre de 2026): busca por el documento completo del
 * trabajador y ofrece sus certificados; los de un periodo van en DescargarVarios (HC-F5-04). No hay lista de trabajadores ni búsqueda por nombre, y el documento no va en la
 * dirección de la página.
 *
 * Qué certificados ve lo decide DocumentoExamen::filtrarParaEmpresa. La respuesta es la misma si el trabajador no
 * existe, si es de otra empresa o si su certificado aún no sale: no revela quién está registrado.
 */
#[Title('Portal de empresa')]
class Certificados extends Component
{
    public string $documento = '';

    /** Lo que se buscó, ya limpio; null antes de la primera búsqueda. */
    #[Locked]
    public ?string $buscado = null;

    #[Computed]
    public function empresa(): ?Empresa
    {
        return $this->usuario()->empresa;
    }

    public function buscar(): void
    {
        $this->buscado = null;
        $this->resetErrorBag();

        // Como se guarda el documento del paciente (DatosPaciente), más los guiones que traen algunos formatos.
        $limpio = mb_strtoupper(str_replace(['.', ' ', ',', '-'], '', $this->documento));

        if ($limpio === '' || mb_strlen($limpio) > 30) {
            $this->addError('documento', 'Escriba el número de documento completo.');

            return;
        }

        $clave = 'portal-busqueda:'.$this->usuario()->id;

        if (RateLimiter::tooManyAttempts($clave, (int) config('portal.busquedas_por_minuto'))) {
            $this->addError('documento', 'Hizo muchas búsquedas seguidas. Espere '.RateLimiter::availableIn($clave).' segundos.');

            return;
        }

        RateLimiter::hit($clave);
        $this->buscado = $limpio;
    }

    /**
     * Los certificados encontrados, por trabajador: un mismo número puede ser de dos tipos de documento.
     *
     * @return Coleccion<int, Collection<int, DocumentoExamen>>
     */
    #[Computed]
    public function trabajadores(): Coleccion
    {
        $empresaId = $this->usuario()->empresa_id;

        if ($this->buscado === null || $empresaId === null) {
            return collect();
        }

        $consulta = DocumentoExamen::query()
            ->with(['examen.tipoExamen', 'examen.orden.tipoEvaluacion', 'examen.orden.paciente.tipoDocumento'])
            ->whereHas('examen.orden.paciente', fn ($q) => $q->where('numero_documento', $this->buscado));
        DocumentoExamen::filtrarParaEmpresa($consulta, $empresaId);

        return $consulta->get()
            ->sortByDesc(fn (DocumentoExamen $d) => $d->examen->iniciado_en)
            ->groupBy(fn (DocumentoExamen $d) => $d->examen->orden->paciente_id)
            ->toBase();
    }

    private function usuario(): User
    {
        $usuario = auth()->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }

    public function render(): View
    {
        return view('livewire.portal.certificados');
    }
}
