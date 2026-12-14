<?php

namespace App\Livewire\Registro\Consentimientos;

use App\Actions\Consentimientos\RegistrarConsentimiento;
use App\Enums\Firmante;
use App\Enums\TipoTextoLegal;
use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\TextoLegal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Consentimiento de una orden (HC-F1-06; maqueta aprobada el 11 de diciembre de 2026).
 *
 * Sin firmar: muestra la versión vigente del consentimiento y de la autorización de datos, una casilla para
 * aceptar cada uno y el recuadro de firma (Alpine + signature_pad). Firmado: lo muestra en solo lectura, con
 * la versión exacta que se aceptó. Registrar la firma exige "ordenes.gestionar"; verlo, poder ver la orden.
 */
class ConsentimientoOrden extends Component
{
    #[Locked]
    public Paciente $paciente;

    #[Locked]
    public Orden $orden;

    /**
     * Versión de cada texto que se mostró al abrir la pantalla: tipo => id. Es la que se acepta; si mientras
     * tanto se publica otra, la Acción no registra.
     *
     * @var array<string, int>
     */
    #[Locked]
    public array $textosMostrados = [];

    /** @var array<string, bool> tipo => aceptado */
    public array $aceptados = [];

    public function mount(Paciente $paciente, Orden $orden): void
    {
        abort_unless($orden->paciente_id === $paciente->id, 404);
        $this->authorize('view', $orden);
        $this->authorize('viewAny', Consentimiento::class);

        $this->paciente = $paciente;
        $this->orden = $orden;

        foreach (TipoTextoLegal::cases() as $tipo) {
            $vigente = TextoLegal::vigente($tipo);
            if ($vigente !== null) {
                $this->textosMostrados[$tipo->value] = $vigente->id;
            }
            $this->aceptados[$tipo->value] = false;
        }
    }

    /**
     * @param  string  $firma  PNG en data-URI desde el recuadro de firma.
     */
    public function registrar(string $firma = ''): void
    {
        $this->authorize('create', Consentimiento::class);
        $this->resetErrorBag();

        $aceptados = array_filter(
            $this->textosMostrados,
            fn (int $id, string $tipo) => (bool) ($this->aceptados[$tipo] ?? false),
            ARRAY_FILTER_USE_BOTH,
        );

        $usuario = auth()->user();
        abort_if($usuario === null, 403);

        app(RegistrarConsentimiento::class)($this->orden, $aceptados, $firma, $usuario);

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
     * @return Collection<int, TextoLegal>
     */
    #[Computed]
    public function textos(): Collection
    {
        return TextoLegal::query()->whereIn('id', array_values($this->textosMostrados))->get()
            ->sortBy(fn (TextoLegal $texto) => array_search($texto->tipo, TipoTextoLegal::cases(), true))
            ->values();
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
        $textos = $this->textos();

        return view('livewire.registro.consentimientos.consentimiento-orden', [
            'firmado' => $this->firmados()->isNotEmpty(),
            'hayBorrador' => $textos->contains(fn (TextoLegal $texto) => $texto->es_borrador),
            'borradorPermitido' => (bool) config('consentimientos.permitir_borrador'),
            'faltanTextos' => count($this->textosMostrados) < count(TipoTextoLegal::cases()),
        ])->title("Consentimiento de la orden {$this->orden->numero}");
    }
}
