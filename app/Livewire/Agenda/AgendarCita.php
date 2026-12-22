<?php

namespace App\Livewire\Agenda;

use App\Actions\Agenda\AgendarExamenes;
use App\Actions\Agenda\ReprogramarCita;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use App\Support\Agenda\BloquesLibres;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Poner una cita a los exámenes de una orden, o cambiar la hora de una que ya existe (HC-F2-01; maqueta
 * aprobada el 14 de diciembre de 2026). Solo muestra las horas libres de la profesional elegida. Se abre
 * desde las órdenes del paciente o desde una hora libre de la agenda (?hora= y ?profesional=), a la que vuelve.
 */
class AgendarCita extends Component
{
    use ConSemana;

    #[Locked]
    public Paciente $paciente;

    #[Locked]
    public Orden $orden;

    /** Cita que se cambia de hora; null si es nueva. */
    #[Locked]
    public ?Cita $cita = null;

    /** @var list<int|string> */
    public array $examenes = [];

    public int|string|null $profesionalId = null;

    /** Hora elegida: "2026-12-15 09:20". */
    public string $inicio = '';

    /** Se abrió desde una hora libre de la agenda: al terminar vuelve a ella. */
    #[Locked]
    public bool $desdeAgenda = false;

    public function mount(Paciente $paciente, Orden $orden, ?Cita $cita = null): void
    {
        abort_unless($orden->paciente_id === $paciente->id, 404);

        $this->paciente = $paciente;
        $this->orden = $orden;

        if ($cita?->exists) {
            abort_unless($cita->orden_id === $orden->id, 404);
            $this->authorize('update', $cita);
            $this->cita = $cita;

            if (! $cita->sePuedeCambiar()) {
                $this->volver('aviso', 'Esa cita ya no se puede cambiar: se canceló o la atención empezó.');

                return;
            }

            $this->profesionalId = $cita->profesional_id;

            if ($this->semana === '') {
                $this->irA($cita->inicio->isFuture() ? $cita->inicio : CarbonImmutable::today());
            }

            return;
        }

        $this->authorize('create', Cita::class);
        $this->examenes = $this->porAgendar()->modelKeys();

        if ($this->examenes === []) {
            $this->volver('aviso', 'Esa orden no tiene exámenes por agendar.');

            return;
        }

        // La Doctora agenda consigo misma, salvo que elija a otra; si solo hay una profesional, es ella.
        $propia = auth()->user()?->profesional?->id;
        $ids = $this->profesionales()->modelKeys();
        $this->profesionalId = in_array($propia, $ids, true) ? $propia : (count($ids) === 1 ? $ids[0] : null);
        $this->proponerHora(request()->query('hora'), request()->integer('profesional'));
    }

    /** Deja elegida la hora libre que se tocó en la agenda; si ya se ocupó, lo dice y muestra las demás. */
    private function proponerHora(mixed $hora, int $profesionalId): void
    {
        $inicio = is_string($hora) ? self::horaValida($hora) : null;
        $profesional = $this->profesionales()->firstWhere('id', $profesionalId);

        if ($inicio === null || $profesional === null) {
            return;
        }

        $this->desdeAgenda = true;
        $this->profesionalId = $profesional->id;
        $this->irA($inicio);

        if (BloquesLibres::queEmpieza($profesional, $inicio) === null) {
            $this->addError('inicio', 'Esa hora ya no está libre. Elija otra.');

            return;
        }

        $this->inicio = $inicio->format('Y-m-d H:i');
    }

    /** "2026-12-15 09:20" como fecha, o null si no tiene esa forma o no existe. */
    public static function horaValida(string $hora): ?CarbonImmutable
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}\z/', $hora) !== 1) {
            return null;
        }

        $inicio = CarbonImmutable::createFromFormat('!Y-m-d H:i', $hora);

        return $inicio?->format('Y-m-d H:i') === $hora ? $inicio : null;
    }

    public function updatedProfesionalId(): void
    {
        $this->inicio = '';
    }

    public function elegir(string $inicio): void
    {
        $this->resetErrorBag();
        $this->inicio = $inicio;
    }

    /** Solo en la agenda propia: cada profesional publica sus horas (DisponibilidadPolicy). */
    #[Computed]
    public function puedeAbrirAgenda(): bool
    {
        $usuario = auth()->user();

        return $usuario !== null
            && $usuario->can('create', Disponibilidad::class)
            && $usuario->profesional?->id === (int) $this->profesionalId;
    }

    public function guardar(): void
    {
        $this->cita ? $this->authorize('update', $this->cita) : $this->authorize('create', Cita::class);
        $this->resetErrorBag();

        $profesional = $this->profesionales()->firstWhere('id', (int) $this->profesionalId);

        if ($profesional === null) {
            throw ValidationException::withMessages(['profesional' => 'Elija la profesional.']);
        }

        $inicio = self::horaValida($this->inicio);

        if ($inicio === null) {
            throw ValidationException::withMessages(['inicio' => 'Elija una hora.']);
        }

        try {
            $cita = $this->cita
                ? app(ReprogramarCita::class)($this->cita, $profesional, $inicio)
                : app(AgendarExamenes::class)($this->orden, array_map(intval(...), $this->examenes), $profesional, $inicio);
        } catch (ValidationException $e) {
            // Si la hora se ocupó mientras tanto, deja de estar elegida y la lista se vuelve a pintar sin ella.
            if (array_key_exists('inicio', $e->errors())) {
                $this->inicio = '';
            }

            throw $e;
        }

        $mensaje = ($this->cita ? 'Cita cambiada' : 'Cita agendada').": {$cita->cuando()}, con {$profesional->usuario->name}.";

        if ($this->desdeAgenda) {
            session()->flash('estado', $mensaje);
            $this->redirect($this->rutaAgenda($cita->inicio, $profesional->id), navigate: true);

            return;
        }

        $this->volver('estado', $mensaje);
    }

    /**
     * @return Collection<int, Examen>
     */
    #[Computed]
    public function porAgendar(): Collection
    {
        return $this->orden->examenes()->with('tipoExamen')->orderBy('id')->get()
            ->filter(fn (Examen $examen) => $examen->sePuedeAgendar())
            ->values();
    }

    /**
     * @return Collection<int, Profesional>
     */
    #[Computed]
    public function profesionales(): Collection
    {
        return Profesional::queAtienden()->with('usuario')->get()->sortBy('usuario.name')->values();
    }

    /**
     * Horas libres de la semana por día (Y-m-d).
     *
     * @return array<string, list<Bloque>>
     */
    private function libresPorDia(): array
    {
        $profesional = $this->profesionales()->firstWhere('id', (int) $this->profesionalId);

        if ($profesional === null) {
            return [];
        }

        $porDia = [];

        foreach (BloquesLibres::de($profesional, $this->lunes(), $this->lunes()->addWeek(), $this->cita) as $bloque) {
            $porDia[$bloque->inicio->format('Y-m-d')][] = $bloque;
        }

        return $porDia;
    }

    private function rutaAgenda(CarbonImmutable $dia, int|string|null $profesionalId): string
    {
        return route('agenda.index', ['semana' => $dia->format('Y-m-d'), 'profesional' => $profesionalId]);
    }

    private function volver(string $clave, string $mensaje): void
    {
        session()->flash($clave, $mensaje);
        $this->redirectRoute('pacientes.editar', ['paciente' => $this->paciente, 'seccion' => 'ordenes'], navigate: true);
    }

    public function render(): View
    {
        $examenes = $this->cita
            ? $this->cita->examenes()->with('tipoExamen')->orderBy('id')->get()
            : $this->porAgendar()->whereIn('id', array_map(intval(...), $this->examenes));

        $elegida = self::horaValida($this->inicio);

        return view('livewire.agenda.agendar-cita', [
            'regreso' => $this->desdeAgenda
                ? $this->rutaAgenda($elegida ?? $this->lunes(), $this->profesionalId)
                : route('pacientes.editar', ['paciente' => $this->paciente, 'seccion' => 'ordenes']),
            'dias' => $this->dias(),
            'tituloSemana' => $this->tituloSemana(),
            'libres' => $this->libresPorDia(),
            // Con la orden, «Mi disponibilidad» ofrece volver a agendar esta cita.
            'abrirAgenda' => route('agenda.disponibilidad', ['semana' => $this->lunes()->format('Y-m-d')] + ($this->cita ? [] : ['orden' => $this->orden->id])),
            'nombresExamenes' => $examenes->map(fn (Examen $e) => $e->tipoExamen->nombre)->join(', ', ' y '),
            'elegida' => $elegida?->translatedFormat('l j \d\e F, H:i'),
        ])->title($this->cita ? 'Cambiar la hora de la cita' : 'Agendar cita');
    }
}
