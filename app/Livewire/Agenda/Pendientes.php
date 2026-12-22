<?php

namespace App\Livewire\Agenda;

use App\Enums\EstadoExamen;
use App\Enums\Permiso;
use App\Livewire\AbreHistorias;
use App\Models\Catalogos\TipoExamen;
use App\Models\Cita;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\Orden;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Exámenes sin cerrar de órdenes recientes (HC-F2-02; plan §4.3 y §5): Asignados (con los Aplazados, que también
 * esperan cita), En proceso e Incumplidos. Los cerrados y cancelados, y las órdenes más viejas que
 * config('clinico.pendientes_dias'), salen solos de aquí y siguen en el buscador.
 */
#[Title('Pendientes')]
class Pendientes extends Component
{
    use AbreHistorias {
        abrirHistoria as private abrirLaHistoria;
    }
    use CancelaExamenes, MarcaNoSePresento, SacaExamenesDeCita, WithPagination;

    private const PESTANAS = [
        'asignados' => ['Asignados', [EstadoExamen::Asignado, EstadoExamen::Aplazado]],
        'en_proceso' => ['En proceso', [EstadoExamen::EnProceso]],
        'incumplidos' => ['Incumplidos', [EstadoExamen::NoSePresento]],
    ];

    #[Url(except: 'asignados')]
    public string $pestana = 'asignados';

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: '')]
    public string $convenio = '';

    #[Url(except: '')]
    public string $examen = '';

    /** "sin_cita", "ya_paso", "proximas" o vacío. */
    #[Url(except: '')]
    public string $cita = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Cita::class);
        $this->authorize('viewAny', Orden::class);

        if (! array_key_exists($this->pestana, self::PESTANAS)) {
            $this->pestana = 'asignados';
        }
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['buscar', 'convenio', 'examen', 'cita'], true)) {
            $this->resetPage();
        }
    }

    public function irA(string $pestana): void
    {
        $this->pestana = array_key_exists($pestana, self::PESTANAS) ? $pestana : 'asignados';
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Examen>
     */
    #[Computed]
    public function examenes(): LengthAwarePaginator
    {
        return $this->consulta($this->pestana)
            ->with(['tipoExamen', 'cita.examenes', 'orden.paciente.tipoDocumento', 'orden.empresaConvenio'])
            ->join('ordenes', 'ordenes.id', '=', 'examenes.orden_id')
            ->select('examenes.*')
            ->orderBy('ordenes.fecha')
            ->orderBy('ordenes.consecutivo')
            ->orderBy('examenes.id')
            ->paginate((int) config('clinico.ordenes_por_pagina'));
    }

    /** Como AbreHistorias, pero su aviso va en "historia": aquí "examen" es un filtro. */
    public function abrirHistoria(int $citaId, int $examenId): void
    {
        $this->resetErrorBag();

        try {
            $this->abrirLaHistoria($citaId, $examenId);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['historia' => $e->getMessage()]);
        }
    }

    /** La historia se abre desde el día de la cita y solo la abre su profesional (IniciarExamen). */
    public function sePuedeAbrir(Examen $examen): bool
    {
        return $examen->estado === EstadoExamen::Asignado
            && $examen->cita !== null
            && ! $examen->cita->inicio->startOfDay()->isFuture()
            && auth()->user()?->can('diligenciar', $examen) === true;
    }

    /** «No se presentó» se marca en la agenda propia, o en cualquiera si se pueden ver todas. */
    public function sePuedeMarcar(Cita $cita): bool
    {
        return $cita->sePuedeMarcarIncumplida()
            && auth()->user()?->can('update', $cita) === true
            && ($this->veTodasLasAgendas() || $cita->profesional_id === auth()->user()->profesional?->id);
    }

    protected function citaPropia(int $citaId): Cita
    {
        return Cita::with('orden.paciente')
            ->when(! $this->veTodasLasAgendas(), fn (Builder $q) => $q->where('profesional_id', auth()->user()->profesional->id ?? 0))
            ->findOrFail($citaId);
    }

    private function veTodasLasAgendas(): bool
    {
        return auth()->user()?->can(Permiso::VerTodasLasAgendas->value) === true;
    }

    protected function ordenPropia(int $ordenId): Orden
    {
        return Orden::findOrFail($ordenId);
    }

    protected function examenPropio(int $examenId): Examen
    {
        return Examen::findOrFail($examenId);
    }

    protected function alSacarExamen(Examen $examen): void
    {
        unset($this->examenes);
        session()->now('estado', $examen->estado === EstadoExamen::Aplazado ? 'Examen aplazado. Ya se puede agendar de nuevo.' : 'Examen cancelado. Su orden sigue en el buscador.');
    }

    protected function alCancelarExamenes(): void
    {
        unset($this->examenes);
        session()->now('estado', 'Examen cancelado. Su orden sigue en el buscador.');
    }

    /** @return Builder<Examen> */
    private function consulta(string $pestana): Builder
    {
        $desde = CarbonImmutable::today()->subDays((int) config('clinico.pendientes_dias'));

        return Examen::query()
            ->whereIn('examenes.estado', self::PESTANAS[$pestana][1] ?? [])
            ->whereHas('orden', fn (Builder $q) => $q
                ->where('fecha', '>=', $desde)
                ->buscar($this->buscar)
                ->when($this->convenio !== '', fn (Builder $q) => $q->where('empresa_convenio_id', (int) $this->convenio)))
            ->when($this->examen !== '', fn (Builder $q) => $q->where('tipo_examen_id', (int) $this->examen))
            ->when($this->cita === 'sin_cita', fn (Builder $q) => $q->whereNull('cita_id'))
            ->when($this->cita === 'ya_paso', fn (Builder $q) => $q->whereHas('cita', fn ($c) => $c->where('inicio', '<', now())))
            ->when($this->cita === 'proximas', fn (Builder $q) => $q->whereHas('cita', fn ($c) => $c->where('inicio', '>=', now())));
    }

    public function render(): View
    {
        return view('livewire.agenda.pendientes', [
            'pestanas' => collect(self::PESTANAS)->map(fn (array $p, string $clave) => ['titulo' => $p[0], 'total' => $this->consulta($clave)->count()]),
            'convenios' => Empresa::conOrdenes('empresa_convenio_id')->get(),
            'tiposExamen' => TipoExamen::orderBy('orden')->orderBy('nombre')->get(),
            'dias' => (int) config('clinico.pendientes_dias'),
        ]);
    }
}
