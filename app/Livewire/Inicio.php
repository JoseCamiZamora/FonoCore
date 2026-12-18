<?php

namespace App\Livewire;

use App\Actions\Examenes\IniciarExamen;
use App\Enums\Permiso;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Support\Inicio\ResumenInicio;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Inicio del área interna (HC-F5-06; maqueta aprobada el 17 de diciembre de 2026). Lo que se ve depende de los
 * permisos, no del rol: quien diligencia historias ve su día de atención; quien agenda para todas las profesionales,
 * las citas de todas y lo que falta resolver. Quien tiene los dos permisos ve las dos partes.
 */
#[Title('Inicio')]
class Inicio extends Component
{
    public string $documento = '';

    /** Busca al paciente que llegó: abre su ficha, o el registro si no existe. */
    public function buscarDocumento(): void
    {
        $this->authorize('viewAny', Paciente::class);
        $numero = (string) preg_replace('/[^0-9A-Za-z]/', '', $this->documento);

        if ($numero === '') {
            $this->addError('documento', 'Escriba el número de documento.');

            return;
        }

        $pacientes = Paciente::where('numero_documento', $numero)->limit(2)->pluck('id');

        match ($pacientes->count()) {
            1 => $this->redirectRoute('pacientes.editar', $pacientes->first(), navigate: true),
            0 => $this->sinPaciente($numero),
            default => $this->redirectRoute('pacientes.index', ['q' => $numero], navigate: true),
        };
    }

    /** Abre la historia de un examen de su cita de hoy, como lo hace la agenda. */
    public function abrirHistoria(int $citaId, int $examenId): void
    {
        $profesional = $this->profesional() ?? abort(403);
        $examen = Cita::where('profesional_id', $profesional->id)->findOrFail($citaId)->examenes->firstWhere('id', $examenId) ?? abort(404);
        $this->authorize('diligenciar', $examen);

        app(IniciarExamen::class)($examen, $profesional);
        $this->redirectRoute('hc.diligenciar', $examen, navigate: true);
    }

    private function sinPaciente(string $numero): void
    {
        if (auth()->user()?->can('create', Paciente::class) !== true) {
            $this->addError('documento', "No hay un paciente con el documento {$numero}.");

            return;
        }

        session()->flash('aviso', "No hay un paciente con el documento {$numero}. Regístrelo aquí.");
        $this->redirectRoute('pacientes.registrar', navigate: true);
    }

    private function profesional(): ?Profesional
    {
        $usuario = auth()->user();

        return $usuario?->can(Permiso::DiligenciarHistoriaClinica->value) ? $usuario->profesional : null;
    }

    public function render(): View
    {
        $usuario = auth()->user();
        $profesional = $this->profesional();
        $agendaDeTodas = $usuario?->can(Permiso::VerTodasLasAgendas->value) === true;
        $hora = (int) now()->format('G');

        return view('livewire.inicio', [
            'saludo' => ($hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches')).', '.strtok((string) $usuario?->name, ' '),
            'profesional' => $profesional,
            'citasDeHoy' => $profesional ? ResumenInicio::citasDeHoy($profesional) : null,
            'sinCerrar' => $profesional ? ResumenInicio::historiasSinCerrar($profesional) : null,
            'proximos' => $profesional ? ResumenInicio::proximosDias($profesional) : null,
            'agendaDeTodas' => $agendaDeTodas,
            'citasQueSiguen' => $agendaDeTodas ? ResumenInicio::citasQueSiguen() : null,
            'porResolver' => $agendaDeTodas ? ResumenInicio::porResolver() : null,
            'horasLibres' => $agendaDeTodas ? ResumenInicio::horasLibres() : null,
            'buscaPacientes' => $usuario?->can('viewAny', Paciente::class) === true,
            'registraPacientes' => $usuario?->can('create', Paciente::class) === true,
        ]);
    }
}
