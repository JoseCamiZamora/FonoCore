<?php

namespace App\Livewire\Agenda;

use App\Actions\Examenes\IniciarExamen;
use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Enums\Permiso;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Examen;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use App\Support\Agenda\BloquesLibres;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Bloques;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Agenda por día o por semana (HC-F2-02; maqueta aprobada el 14 de diciembre de 2026).
 *
 * La profesional ve solo sus citas; quien tiene "agenda.ver_todas" (Registrador) elige de quién. Muestra las
 * programadas y las incumplidas, junto con las horas libres para agendar en ellas (F5-11); una cancelada sale de la
 * agenda y su orden sigue en el buscador. No muestra
 * contenido clínico: la profesional abre la historia desde aquí (HC-F3-01).
 *
 * @property-read Profesional|null $profesional
 */
#[Title('Agenda')]
class Agenda extends Component
{
    use AgendaHorasLibres, CancelaCitas, ConSemana, MarcaNoSePresento, SacaExamenesDeCita;

    #[Url(except: 'dia')]
    public string $vista = 'dia';

    /** Profesional elegida por quien ve todas las agendas; para los demás no cuenta. */
    #[Url(as: 'profesional', except: '')]
    public string $profesionalId = '';

    public ?int $citaId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Cita::class);
        $this->citaId = request()->integer('cita') ?: null; // Desde Inicio: la cita que hay que resolver.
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
     * Días que se ven sin horas publicadas, con el enlace para publicarlas con la fecha ya puesta. Solo en la agenda
     * propia y desde hoy.
     *
     * @param  list<CarbonImmutable>  $dias
     * @return array<string, string> Y-m-d => ruta
     */
    private function diasPorPublicar(array $dias): array
    {
        if (! $this->publicaAqui()) {
            return [];
        }

        $publicados = Disponibilidad::where('profesional_id', $this->profesional?->id)
            ->entre($dias[0], $dias[count($dias) - 1]->addDay())
            ->get()
            ->map(fn (Disponibilidad $d) => $d->inicio->format('Y-m-d'))
            ->all();

        $porPublicar = [];

        foreach ($dias as $dia) {
            if ($dia >= CarbonImmutable::today() && ! in_array($clave = $dia->format('Y-m-d'), $publicados, true)) {
                $porPublicar[$clave] = route('agenda.disponibilidad', ['semana' => $clave]);
            }
        }

        return $porPublicar;
    }

    /** La agenda que se ve es la propia y puede publicar en ella (DisponibilidadPolicy). */
    private function publicaAqui(): bool
    {
        $usuario = auth()->user();

        return $usuario !== null
            && $this->profesional?->usuario_id === $usuario->id
            && $usuario->can('create', Disponibilidad::class);
    }

    /**
     * Las horas en que se puede poner una cita; ninguna si no la puede poner quien mira.
     *
     * @return Bloques<int, Bloque>
     */
    private function libres(CarbonImmutable $desde, CarbonImmutable $hasta): Bloques
    {
        return $this->profesional?->activo && auth()->user()?->can('create', Cita::class)
            ? BloquesLibres::de($this->profesional, $desde, $hasta)
            : collect();
    }

    public function render(): View
    {
        $semanal = $this->vista === 'semana';
        $dias = $semanal ? $this->dias() : [$this->fecha()];
        $desde = $semanal ? $this->lunes() : $dias[0];
        $hasta = $semanal ? $desde->addWeek() : $desde->addDay();
        $citas = $this->consulta()->entre($desde, $hasta)->get();
        $libres = $this->libres($desde, $hasta);
        $porPublicar = $this->diasPorPublicar($dias);
        $porVenir = array_filter($dias, fn (CarbonImmutable $dia) => $dia >= CarbonImmutable::today());

        // Citas y horas libres de cada día, en orden de hora.
        $porDia = $citas->toBase()
            ->map(fn (Cita $c) => ['inicio' => $c->inicio, 'cita' => $c])
            ->concat($libres->map(fn (Bloque $b) => ['inicio' => $b->inicio, 'cita' => null]))
            ->sortBy(fn (array $fila) => $fila['inicio']->getTimestamp())
            ->groupBy(fn (array $fila) => $fila['inicio']->format('Y-m-d'));

        return view('livewire.agenda.agenda', [
            'semanal' => $semanal,
            'titulo' => $semanal ? $this->tituloSemana() : $dias[0]->translatedFormat('l j \d\e F \d\e Y'),
            'dias' => $dias,
            'porDia' => $porDia,
            'citas' => $citas,
            'porPublicar' => $porPublicar,
            // Ningún día por venir tiene horas: un solo aviso en vez de un botón por día.
            'nadaPublicado' => $porPublicar !== [] && count($porPublicar) === count($porVenir),
            'misHoras' => $this->publicaAqui() ? route('agenda.disponibilidad', ['semana' => $this->fecha()->format('Y-m-d')]) : null,
            'elegida' => $semanal ? null : ($citas->firstWhere('id', $this->citaId) ?? $citas->first(fn (Cita $c) => $c->fin->isFuture()) ?? $citas->first()),
        ]);
    }
}
