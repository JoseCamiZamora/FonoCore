<?php

namespace App\Livewire\Agenda;

use App\Enums\EstadoExamen;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\TipoExamen;
use App\Models\Cita;
use App\Models\Empresa;
use App\Models\Orden;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * Buscador de órdenes (HC-F2-02; plan §4.3): encuentra cualquiera, también las cerradas, canceladas y antiguas.
 * Los filtros van en la URL, para compartir el enlace. No muestra contenido clínico.
 *
 * El énfasis va con el examen (Tamiz, Sistema Auditivo; Voz, Sistema Fonatorio), así que es un solo filtro.
 */
#[Title('Buscar órdenes')]
class BuscadorOrdenes extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $trabajador = '';

    #[Url(except: '')]
    public string $numero = '';

    #[Url(except: '')]
    public string $convenio = '';

    #[Url(except: '')]
    public string $usuaria = '';

    #[Url(except: '')]
    public string $evaluacion = '';

    #[Url(except: '')]
    public string $examen = '';

    #[Url(except: '')]
    public string $estado = '';

    #[Url(except: '')]
    public string $desde = '';

    #[Url(except: '')]
    public string $hasta = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Cita::class);
        $this->authorize('viewAny', Orden::class);
    }

    public function buscar(): void
    {
        $this->resetPage();
    }

    public function limpiar(): void
    {
        $this->reset('trabajador', 'numero', 'convenio', 'usuaria', 'evaluacion', 'examen', 'estado', 'desde', 'hasta');
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Orden>
     */
    #[Computed]
    public function ordenes(): LengthAwarePaginator
    {
        $estado = EstadoExamen::tryFrom($this->estado);
        $numero = preg_replace('/\D/', '', $this->numero);
        $desde = $this->fechaValida($this->desde);
        $hasta = $this->fechaValida($this->hasta);

        return Orden::query()
            ->with(['paciente.tipoDocumento', 'tipoEvaluacion', 'empresaConvenio', 'empresaUsuaria', 'examenes.tipoExamen'])
            ->when(trim($this->trabajador) !== '', fn (Builder $q) => $q->whereHas('paciente', fn ($p) => $p->buscar($this->trabajador)))
            ->when(trim($this->numero) !== '', fn (Builder $q) => $q->where('consecutivo', $numero !== '' && strlen((string) $numero) <= 18 ? (int) $numero : 0))
            ->when($this->convenio !== '', fn (Builder $q) => $q->where('empresa_convenio_id', (int) $this->convenio))
            ->when($this->usuaria !== '', fn (Builder $q) => $q->where('empresa_usuaria_id', (int) $this->usuaria))
            ->when($this->evaluacion !== '', fn (Builder $q) => $q->where('tipo_evaluacion_id', (int) $this->evaluacion))
            // Examen y estado, del mismo examen: "Voz cerrada" no trae una orden con Voz asignada y Tamiz cerrado.
            ->when($this->examen !== '' || $estado !== null, fn (Builder $q) => $q->whereHas('examenes', fn ($e) => $e
                ->when($this->examen !== '', fn ($e) => $e->where('tipo_examen_id', (int) $this->examen))
                ->when($estado !== null, fn ($e) => $e->where('estado', $estado))))
            ->when($desde, fn (Builder $q) => $q->where('fecha', '>=', $desde))
            ->when($hasta, fn (Builder $q) => $q->where('fecha', '<=', $hasta))
            ->orderByDesc('fecha')
            ->orderByDesc('consecutivo')
            ->paginate((int) config('clinico.ordenes_por_pagina'));
    }

    private function fechaValida(string $fecha): ?string
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $fecha)?->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    public function render(): View
    {
        return view('livewire.agenda.buscador-ordenes', [
            'convenios' => Empresa::conOrdenes('empresa_convenio_id')->get(),
            'usuarias' => Empresa::conOrdenes('empresa_usuaria_id')->get(),
            'evaluaciones' => TipoEvaluacion::orderBy('orden')->orderBy('nombre')->get(),
            'tiposExamen' => TipoExamen::orderBy('orden')->orderBy('nombre')->get(),
            'estados' => EstadoExamen::cases(),
        ]);
    }
}
