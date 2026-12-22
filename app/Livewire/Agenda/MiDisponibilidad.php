<?php

namespace App\Livewire\Agenda;

use App\Actions\Agenda\QuitarDisponibilidad;
use App\Livewire\Forms\DisponibilidadForm;
use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use App\Support\Agenda\CrucesDisponibilidad;
use App\Support\Agenda\DatosDisponibilidad;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Disponibilidad de la profesional que entró (HC-F2-01; maqueta aprobada el 14 de diciembre de 2026): publica
 * las horas en que atiende, ve su semana con lo libre y lo ocupado, y edita o quita cada espacio.
 */
class MiDisponibilidad extends Component
{
    use ConSemana;

    public DisponibilidadForm $form;

    public DisponibilidadForm $edicion;

    #[Locked]
    public ?int $editandoId = null;

    public bool $mostrarEdicion = false;

    /** Orden que se estaba agendando al venir con «Abrir agenda», para poder volver a ella. */
    #[Url(as: 'orden')]
    public int|string|null $ordenId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Disponibilidad::class);
        $this->form->iniciar($this->fechaPropuesta());
    }

    /** El día con que se abrió la pantalla (?semana=), o el primero de atención desde hoy si ese ya pasó o no se atiende. */
    private function fechaPropuesta(): CarbonImmutable
    {
        $fecha = $this->fecha()->max(CarbonImmutable::today());
        $atencion = array_map(intval(...), (array) config('clinico.dias_atencion'));

        return DatosDisponibilidad::diasEntre($fecha, $fecha->addDays(6), $atencion)[0] ?? $fecha;
    }

    #[Computed]
    public function profesional(): ?Profesional
    {
        return auth()->user()?->profesional;
    }

    /** Null si no se vino de agendar, o si esa orden ya no tiene nada por agendar. */
    #[Computed]
    public function volverAAgendar(): ?string
    {
        if (! ctype_digit((string) $this->ordenId) || strlen((string) $this->ordenId) > 18 || ! auth()->user()?->can('create', Cita::class)) {
            return null;
        }

        $orden = Orden::with('examenes')->find((int) $this->ordenId);

        if ($orden === null || ! $orden->examenes->contains(fn (Examen $examen) => $examen->sePuedeAgendar())) {
            return null;
        }

        return route('pacientes.ordenes.agendar', ['paciente' => $orden->paciente_id, 'orden' => $orden, 'semana' => $this->lunes()->format('Y-m-d')]);
    }

    public function publicar(): void
    {
        $this->authorize('create', Disponibilidad::class);
        $this->resetErrorBag();

        $profesional = $this->profesional();
        abort_if($profesional === null, 403);

        $publicacion = $this->form->publicar($profesional);
        $espacios = $publicacion->espacios;
        $primero = $espacios->firstOrFail()->inicio;
        $this->irA($primero);
        $this->form->iniciar($primero);

        session()->now('estado', ($espacios->count() === 1
            ? 'Espacio publicado.'
            : "Se publicaron {$espacios->count()} espacios, del {$primero->format('d/m/Y')} al {$espacios->last()?->inicio->format('d/m/Y')}.")
            .($publicacion->saltados === [] ? '' : ' Se saltaron los días que ya tenían horas: '.CrucesDisponibilidad::enumerar($publicacion->saltados).'.'));
    }

    public function editar(int $id): void
    {
        $disponibilidad = Disponibilidad::findOrFail($id);
        $this->authorize('update', $disponibilidad);

        $this->resetErrorBag();
        $this->edicion->cargar($disponibilidad);
        $this->editandoId = $disponibilidad->id;
        $this->mostrarEdicion = true;
    }

    public function actualizar(): void
    {
        $disponibilidad = Disponibilidad::findOrFail($this->editandoId);
        $this->authorize('update', $disponibilidad);
        $this->resetErrorBag();

        $this->irA($this->edicion->actualizar($disponibilidad)->inicio);
        $this->mostrarEdicion = false;
        session()->now('estado', 'Cambios guardados.');
    }

    public function quitar(): void
    {
        $disponibilidad = Disponibilidad::findOrFail($this->editandoId);
        $this->authorize('delete', $disponibilidad);
        $this->resetErrorBag();

        app(QuitarDisponibilidad::class)($disponibilidad);
        $this->mostrarEdicion = false;
        session()->now('estado', 'Espacio quitado.');
    }

    /**
     * Espacios de la semana por día (Y-m-d), con sus bloques y la cita de cada uno. Una cita que no coincide con
     * los bloques de hoy (se cambió la duración después de ponerla) sale con su propia hora.
     *
     * @return array<string, list<array{espacio: Disponibilidad, filas: list<array{hora: string, cita: Cita|null}>}>>
     */
    private function semanaPorDia(): array
    {
        $profesional = $this->profesional();

        if ($profesional === null) {
            return [];
        }

        $desde = $this->lunes();
        $hasta = $desde->addWeek();

        $citas = Cita::programadas()->where('profesional_id', $profesional->id)->entre($desde, $hasta)
            ->with(['orden.paciente', 'examenes.tipoExamen'])->orderBy('inicio')->get();

        $porDia = [];

        foreach (Disponibilidad::where('profesional_id', $profesional->id)->entre($desde, $hasta)->orderBy('inicio')->get() as $espacio) {
            $propias = $citas->filter(fn (Cita $c) => $c->inicio < $espacio->fin && $c->fin > $espacio->inicio);

            $libres = collect(Bloque::dividir($espacio->inicio, $espacio->fin, $espacio->duracion_minutos))
                ->reject(fn (Bloque $b) => $propias->contains(fn (Cita $c) => $b->seCruzaCon($c->inicio, $c->fin)))
                ->map(fn (Bloque $b) => ['hora' => $b->inicio->format('H:i'), 'cita' => null]);

            $porDia[$espacio->inicio->format('Y-m-d')][] = [
                'espacio' => $espacio,
                'filas' => $propias->toBase()->map(fn (Cita $c) => ['hora' => $c->inicio->format('H:i'), 'cita' => $c])
                    ->concat($libres)->sortBy('hora')->values()->all(),
            ];
        }

        return $porDia;
    }

    public function render(): View
    {
        return view('livewire.agenda.mi-disponibilidad', [
            'puedePublicar' => auth()->user()?->can('create', Disponibilidad::class) ?? false,
            'dias' => $this->dias(),
            'tituloSemana' => $this->tituloSemana(),
            'porDia' => $this->semanaPorDia(),
        ])->title('Mi disponibilidad');
    }
}
