<?php

namespace App\Livewire\Agenda;

use App\Actions\Agenda\MarcarNoSePresento;
use App\Actions\Examenes\IniciarExamen;
use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Enums\Permiso;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Examen;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Agenda por día o por semana (HC-F2-02; maqueta aprobada el 14 de diciembre de 2026).
 *
 * La profesional ve solo sus citas; quien tiene "agenda.ver_todas" (Registrador) elige de quién. Muestra las
 * programadas y las incumplidas; una cancelada sale de la agenda y su orden sigue en el buscador. No muestra
 * contenido clínico: la profesional abre la historia desde aquí (HC-F3-01).
 *
 * @property-read Profesional|null $profesional
 */
#[Title('Agenda')]
class Agenda extends Component
{
    use CancelaCitas, ConSemana, SacaExamenesDeCita;

    #[Url(except: 'dia')]
    public string $vista = 'dia';

    /** Profesional elegida por quien ve todas las agendas; para los demás no cuenta. */
    #[Url(as: 'profesional', except: '')]
    public string $profesionalId = '';

    public ?int $citaId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Cita::class);
    }

    public function verTodas(): bool
    {
        return auth()->user()?->can(Permiso::VerTodasLasAgendas->value) ?? false;
    }

    /**
     * Las que se pueden elegir. Incluye las inactivas: su agenda anterior se sigue consultando.
     *
     * @return Collection<int, Profesional>
     */
    #[Computed]
    public function profesionales(): Collection
    {
        return $this->verTodas()
            ? Profesional::with('usuario')->get()->sortBy([['activo', 'desc'], ['usuario.name', 'asc']])->values()
            : new Collection;
    }

    /** De quién es la agenda que se muestra. */
    #[Computed]
    public function profesional(): ?Profesional
    {
        $propia = auth()->user()?->profesional;

        if (! $this->verTodas()) {
            return $propia;
        }

        return $this->profesionales()->firstWhere('id', (int) $this->profesionalId)
            ?? $propia
            ?? $this->profesionales()->first();
    }

    public function updatedProfesionalId(): void
    {
        $this->citaId = null;
        unset($this->profesional);
    }

    public function cambiarVista(string $vista): void
    {
        $this->vista = $vista === 'semana' ? 'semana' : 'dia';
    }

    public function anterior(): void
    {
        $this->irAlDia($this->vista === 'semana' ? $this->fecha()->subWeek() : $this->diaDeAtencion(-1));
    }

    public function siguiente(): void
    {
        $this->irAlDia($this->vista === 'semana' ? $this->fecha()->addWeek() : $this->diaDeAtencion(1));
    }

    public function irAHoy(): void
    {
        $this->irAlDia(CarbonImmutable::today());
    }

    /** Abre el día de una cita, con ella elegida (desde la semana). */
    public function abrir(int $citaId): void
    {
        $cita = $this->citaPropia($citaId);
        $this->irAlDia($cita->inicio);
        $this->vista = 'dia';
        $this->citaId = $cita->id;
    }

    public function noSePresento(int $citaId): void
    {
        $cita = $this->citaPropia($citaId);
        $this->authorize('update', $cita);
        $this->resetErrorBag();

        app(MarcarNoSePresento::class)($cita);
        session()->now('estado', "{$cita->orden->paciente->nombre_completo} no se presentó. Puede volver a agendar los exámenes cuando quiera.");
    }

    /** Abre la historia de un examen de la cita y la pasa a En proceso (HC-F3-01). */
    public function abrirHistoria(int $citaId, int $examenId): void
    {
        $examen = $this->citaPropia($citaId)->examenes->firstWhere('id', $examenId) ?? abort(404);
        $this->authorize('diligenciar', $examen);
        $this->resetErrorBag();

        app(IniciarExamen::class)($examen, auth()->user()->profesional ?? abort(403));
        $this->redirectRoute('hc.diligenciar', $examen, navigate: true);
    }

    protected function examenPropio(int $examenId): Examen
    {
        return Examen::whereHas('cita', fn (Builder $q) => $q->where('profesional_id', $this->profesional()->id ?? 0))->findOrFail($examenId);
    }

    protected function alSacarExamen(Examen $examen): void
    {
        session()->now('estado', $examen->estado === EstadoExamen::Aplazado
            ? "{$examen->tipoExamen->nombre} quedó Aplazado. Agéndelo de nuevo cuando sepa la fecha."
            : "{$examen->tipoExamen->nombre} quedó Cancelado.");
    }

    protected function citaPropia(int $citaId): Cita
    {
        return $this->consulta()->findOrFail($citaId);
    }

    protected function alCancelar(): void
    {
        $this->citaId = null;
        session()->now('estado', 'Cita cancelada. La hora quedó libre.');
    }

    /** @return Builder<Cita> */
    private function consulta(): Builder
    {
        return Cita::query()
            ->where('profesional_id', $this->profesional()->id ?? 0)
            ->whereIn('estado', [EstadoCita::Programada, EstadoCita::Incumplida])
            ->with(['orden.paciente.tipoDocumento', 'orden.empresaConvenio', 'orden.consentimientos', 'examenes.tipoExamen'])
            ->orderBy('inicio');
    }

    private function irAlDia(CarbonImmutable $fecha): void
    {
        $this->semana = $fecha->format('Y-m-d');
        $this->citaId = null;
    }

    /** El día de atención anterior (-1) o siguiente (1) al que se ve: salta el domingo. */
    private function diaDeAtencion(int $sentido): CarbonImmutable
    {
        $atencion = (array) config('clinico.dias_atencion');
        $dia = $this->fecha();

        do {
            $dia = $dia->addDays($sentido);
        } while ($atencion !== [] && ! in_array($dia->dayOfWeekIso, $atencion, true));

        return $dia;
    }

    /**
     * Enlace para publicar horas en los días que se ven, con la fecha ya puesta. Solo en la agenda propia, si no hay
     * ninguna publicada y todavía se puede (no en días que ya pasaron).
     */
    private function publicarHoras(CarbonImmutable $desde, CarbonImmutable $hasta): ?string
    {
        $usuario = auth()->user();
        $profesional = $this->profesional;

        if ($profesional === null || $profesional->usuario_id !== $usuario?->id || $hasta <= CarbonImmutable::today()
            || ! $usuario->can('create', Disponibilidad::class)
            || Disponibilidad::where('profesional_id', $profesional->id)->entre($desde, $hasta)->exists()) {
            return null;
        }

        return route('agenda.disponibilidad', ['semana' => $desde->max(CarbonImmutable::today())->format('Y-m-d')]);
    }

    public function render(): View
    {
        $semanal = $this->vista === 'semana';
        $desde = $semanal ? $this->lunes() : $this->fecha();
        $hasta = $semanal ? $desde->addWeek() : $desde->addDay();
        $citas = $this->consulta()->entre($desde, $hasta)->get();

        return view('livewire.agenda.agenda', [
            'semanal' => $semanal,
            'titulo' => $semanal ? $this->tituloSemana() : $this->fecha()->translatedFormat('l j \d\e F \d\e Y'),
            'dias' => $semanal ? $this->dias() : [],
            'porDia' => $citas->groupBy(fn (Cita $c) => $c->inicio->format('Y-m-d')),
            'citas' => $citas,
            'publicarHoras' => $this->publicarHoras($desde, $hasta),
            'elegida' => $semanal ? null : ($citas->firstWhere('id', $this->citaId) ?? $citas->first(fn (Cita $c) => $c->fin->isFuture()) ?? $citas->first()),
        ]);
    }
}
