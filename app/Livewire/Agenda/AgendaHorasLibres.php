<?php

namespace App\Livewire\Agenda;

use App\Models\Cita;
use App\Models\Orden;
use App\Models\Profesional;
use App\Support\Agenda\BloquesLibres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Ventana para poner una cita en una hora libre de la agenda (F5-11): se elige una orden que espera cita y se termina
 * en AgendarCita, con la hora y la profesional ya puestas. La vista incluye livewire.agenda.ventana-agendar.
 *
 * @property-read Collection<int, Orden> $ordenesPorAgendar
 */
trait AgendaHorasLibres
{
    /** Órdenes que se muestran en la ventana; con el buscador se llega a las demás. */
    private const ORDENES_EN_VENTANA = 8;

    /** Hora libre elegida: "2026-12-15 09:20". */
    #[Locked]
    public string $horaLibre = '';

    public bool $mostrarAgendar = false;

    public string $buscarOrden = '';

    /** De quién es la agenda que se muestra. */
    abstract public function profesional(): ?Profesional;

    public function abrirHora(string $hora): void
    {
        $this->authorize('create', Cita::class);
        $this->resetErrorBag();

        $profesional = $this->profesional();
        $inicio = AgendarCita::horaValida($hora);

        if ($profesional === null || $inicio === null || BloquesLibres::queEmpieza($profesional, $inicio) === null) {
            $this->addError('cita', 'Esa hora ya no está libre. Elija otra.');

            return;
        }

        $this->horaLibre = $hora;
        $this->buscarOrden = '';
        unset($this->ordenesPorAgendar);
        $this->mostrarAgendar = true;
    }

    /**
     * Órdenes recientes con exámenes que esperan cita, la más antigua primero.
     *
     * @return Collection<int, Orden>
     */
    #[Computed]
    public function ordenesPorAgendar(): Collection
    {
        return Orden::query()
            ->where('fecha', '>=', CarbonImmutable::today()->subDays((int) config('clinico.pendientes_dias')))
            ->whereHas('examenes', fn ($q) => $q->porAgendar())
            ->buscar($this->buscarOrden)
            ->with(['paciente.tipoDocumento', 'empresaConvenio', 'examenes' => fn ($q) => $q->porAgendar()->with('tipoExamen')])
            ->orderBy('fecha')
            ->orderBy('consecutivo')
            ->limit(self::ORDENES_EN_VENTANA)
            ->get();
    }

    public function rutaParaAgendar(Orden $orden): string
    {
        return route('pacientes.ordenes.agendar', [
            'paciente' => $orden->paciente_id,
            'orden' => $orden,
            'profesional' => $this->profesional()?->id,
            'hora' => $this->horaLibre,
        ]);
    }
}
