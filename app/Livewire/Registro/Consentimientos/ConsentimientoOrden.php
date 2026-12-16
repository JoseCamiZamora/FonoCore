<?php

namespace App\Livewire\Registro\Consentimientos;

use App\Actions\Consentimientos\RegistrarConsentimiento;
use App\Enums\Firmante;
use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\Paciente;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Consentimiento de una orden (HC-F1-06; maqueta aprobada el 11 de diciembre de 2026).
 *
 * Sin firmar: muestra la versión vigente del consentimiento y de la autorización de datos, una casilla para
 * aceptarlos y el recuadro de firma (Alpine + signature_pad). Firmado: lo muestra en solo lectura, con
 * la versión exacta que se aceptó. Registrar la firma exige "pacientes.gestionar"; verlo, poder ver la orden.
 */
class ConsentimientoOrden extends Component
{
    use FirmaTextos;

    #[Locked]
    public Paciente $paciente;

    #[Locked]
    public Orden $orden;

    public function mount(Paciente $paciente, Orden $orden): void
    {
        abort_unless($orden->paciente_id === $paciente->id, 404);
        $this->authorize('view', $orden);
        $this->authorize('viewAny', Consentimiento::class);

        $this->paciente = $paciente;
        $this->orden = $orden;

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

        app(RegistrarConsentimiento::class)($this->cubreLasSiguientes() ? $this->paciente : $this->orden, $this->textosAceptados(), $firma, $usuario);

        session()->flash('estado', 'Consentimiento registrado.');
        $this->redirectRoute('pacientes.ordenes.consentimiento', ['paciente' => $this->paciente, 'orden' => $this->orden], navigate: true);
    }

    /**
     * @return Collection<int, Consentimiento>
     */
    #[Computed]
    public function firmados(): Collection
    {
        return $this->orden->consentimientos()->with(['textoLegal', 'registrador'])->orderBy('id')->get();
    }

    /**
     * Si el paciente aún no tiene su firma única, la de esta orden lo es: queda a su nombre y la heredan las demás. No
     * si firma un acompañante ni si la orden ya no tiene exámenes abiertos.
     */
    #[Computed]
    public function cubreLasSiguientes(): bool
    {
        return ! $this->orden->requiere_acompanante
            && $this->paciente->puedeFirmar()
            && $this->paciente->firmaVigente()->isEmpty()
            && Orden::whereKey($this->orden->id)->conExamenesAbiertos()->exists();
    }

    /**
     * Quién firma: el paciente o, si la orden requiere acompañante, el acompañante.
     *
     * @return array{rol: Firmante, nombre: string, documento: string}
     */
    #[Computed]
    public function firmante(): array
    {
        return $this->orden->requiere_acompanante
            ? ['rol' => Firmante::Acompanante, 'nombre' => (string) $this->orden->acompanante_nombre, 'documento' => (string) $this->orden->acompanante_documento]
            : ['rol' => Firmante::Paciente, 'nombre' => $this->paciente->nombre_completo, 'documento' => $this->paciente->numero_documento];
    }

    public function render(): View
    {
        return view('livewire.registro.consentimientos.consentimiento-orden', [
            'firmado' => $this->firmados()->isNotEmpty(),
        ] + $this->datosDeTextos())->title("Consentimiento de la orden {$this->orden->numero}");
    }
}
