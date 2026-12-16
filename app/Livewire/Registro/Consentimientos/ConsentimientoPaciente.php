<?php

namespace App\Livewire\Registro\Consentimientos;

use App\Actions\Consentimientos\RegistrarConsentimiento;
use App\Enums\Firmante;
use App\Models\Consentimiento;
use App\Models\Paciente;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Firma única del paciente (decisión del 16 de diciembre de 2026). Se abre al terminar de registrarlo: firma una vez
 * el consentimiento y la autorización de datos, y sus órdenes la heredan. Si ya firmó la versión vigente, la muestra
 * en solo lectura. Un menor de edad no firma aquí: lo hace su acompañante en cada orden.
 */
class ConsentimientoPaciente extends Component
{
    use FirmaTextos;

    #[Locked]
    public Paciente $paciente;

    public function mount(Paciente $paciente): void
    {
        $this->authorize('view', $paciente);
        $this->authorize('viewAny', Consentimiento::class);
        $this->paciente = $paciente;

        if (! $paciente->puedeFirmar()) {
            session()->flash('aviso', $paciente->registro_completo
                ? 'Es menor de edad: firma su acompañante en cada orden.'
                : 'Complete el registro del paciente antes de que firme.');
            $this->redirectRoute('pacientes.editar', $paciente, navigate: true);

            return;
        }

        $this->mostrarTextosVigentes();
    }

    /**
     * @param  string  $firma  PNG en data-URI desde el recuadro de firma.
     */
    public function registrar(string $firma = ''): void
    {
        $this->authorize('create', Consentimiento::class);
        $this->resetErrorBag();

        $usuario = auth()->user();
        abort_if($usuario === null, 403);

        app(RegistrarConsentimiento::class)($this->paciente, $this->textosAceptados(), $firma, $usuario);

        session()->flash('estado', 'Firma registrada. Cubre las órdenes del paciente.');
        $this->redirectRoute('pacientes.editar', ['paciente' => $this->paciente, 'seccion' => 'ordenes'], navigate: true);
    }

    /**
     * @return Collection<int, Consentimiento>
     */
    #[Computed]
    public function firmados(): Collection
    {
        return $this->paciente->firmaVigente()->load(['textoLegal', 'registrador']);
    }

    /**
     * @return array{rol: Firmante, nombre: string, documento: string}
     */
    #[Computed]
    public function firmante(): array
    {
        return ['rol' => Firmante::Paciente, 'nombre' => $this->paciente->nombre_completo, 'documento' => $this->paciente->numero_documento];
    }

    public function render(): View
    {
        return view('livewire.registro.consentimientos.consentimiento-paciente', [
            'firmado' => $this->firmados()->isNotEmpty(),
        ] + $this->datosDeTextos())->title('Firma del paciente');
    }
}
