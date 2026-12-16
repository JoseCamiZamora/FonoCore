<?php

namespace App\Livewire\Registro\Ordenes;

use App\Livewire\Forms\OrdenForm;
use App\Models\Catalogos\Catalogo;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\TipoExamen;
use App\Models\Catalogos\Turno;
use App\Models\Orden;
use App\Models\Paciente;
use App\Support\Ordenes\DatosOrden;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Nueva orden de un paciente (HC-F1-05; maqueta aprobada el 11 de diciembre de 2026).
 *
 * Se abre desde la ficha del paciente. La empresa convenio se propone desde la empresa actual del paciente;
 * la usuaria solo se pide si se marca que es otra. El acompañante es obligatorio si el paciente es menor
 * de edad a la fecha de la orden (calculado en el servidor) o si se marca. Al crearla se abre la firma del
 * consentimiento (HC-F1-06).
 */
class FormularioOrden extends Component
{
    #[Locked]
    public Paciente $paciente;

    public OrdenForm $form;

    public function mount(Paciente $paciente): void
    {
        $this->authorize('view', $paciente);
        $this->authorize('create', Orden::class);
        $this->paciente = $paciente;

        if (! $paciente->registro_completo) {
            session()->flash('aviso', 'El registro del paciente está incompleto. Complételo para poder crearle una orden.');
            $this->redirectRoute('pacientes.editar', $paciente, navigate: true);

            return;
        }

        $this->form->fecha = CarbonImmutable::today()->format('Y-m-d');
        $this->form->tipo_evaluacion_id = $this->tiposEvaluacion()->first()?->id;

        if (! $paciente->es_independiente && $paciente->empresa?->activo) {
            $this->form->empresa_convenio_id = $paciente->empresa_id;
        }
    }

    public function updatedFormOtraEmpresaUsuaria(bool $otra): void
    {
        if (! $otra) {
            $this->form->empresa_usuaria_id = null;
            $this->resetValidation('form.empresa_usuaria_id');
        }
    }

    public function updatedFormResponsableEsOtro(bool $otro): void
    {
        if (! $otro) {
            $this->resetValidation(['form.responsable_nombre', 'form.responsable_documento', 'form.responsable_parentesco', 'form.responsable_telefono']);
        }
    }

    public function guardar(): void
    {
        $this->authorize('create', Orden::class);

        // Los errores vienen de la Acción (no de $this->validate()), así que los del intento anterior se limpian aquí.
        $this->resetErrorBag();

        $orden = $this->form->guardar($this->paciente);
        $examenes = $orden->examenes->count();

        $creada = "Orden {$orden->numero} creada con {$examenes} ".($examenes === 1 ? 'examen' : 'exámenes').'.';

        if ($orden->tieneConsentimiento()) {
            session()->flash('estado', "{$creada} El paciente ya firmó.");
            $this->redirectRoute('pacientes.editar', ['paciente' => $this->paciente, 'seccion' => 'ordenes'], navigate: true);

            return;
        }

        // Si el paciente no ha firmado, o firma un acompañante, se firma ahora (HC-F1-06); «Firmar después» vuelve a la ficha.
        session()->flash('estado', "{$creada} Falta el consentimiento.");
        $this->redirectRoute('pacientes.ordenes.consentimiento', ['paciente' => $this->paciente, 'orden' => $orden], navigate: true);
    }

    #[Computed]
    public function edad(): ?int
    {
        return DatosOrden::edadEn($this->paciente, $this->form->fecha);
    }

    #[Computed]
    public function esMenor(): bool
    {
        return DatosOrden::esMenorDeEdad($this->paciente, $this->form->fecha);
    }

    /**
     * Exámenes que se pueden pedir: activos y con énfasis configurado.
     *
     * @return Collection<int, TipoExamen>
     */
    #[Computed]
    public function tiposExamen(): Collection
    {
        $enfasis = (array) config('ordenes.enfasis_por_examen');

        return TipoExamen::activos()
            ->whereIn('codigo', array_keys($enfasis))
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();
    }

    /** @return Collection<int, TipoEvaluacion> */
    private function tiposEvaluacion(): Collection
    {
        return $this->opciones(TipoEvaluacion::class);
    }

    /**
     * @template T of Catalogo
     *
     * @param  class-string<T>  $modelo
     * @return Collection<int, T>
     */
    private function opciones(string $modelo): Collection
    {
        return $modelo::activos()->orderBy('orden')->orderBy('nombre')->get();
    }

    public function render(): View
    {
        $enfasis = (array) config('ordenes.enfasis_por_examen');

        return view('livewire.registro.ordenes.formulario-orden', [
            'tiposEvaluacion' => $this->tiposEvaluacion(),
            'turnos' => $this->opciones(Turno::class),
            'rangosSalariales' => $this->opciones(RangoSalarial::class),
            'fuentesExposicion' => $this->opciones(FuenteExposicion::class),
            'nombresEnfasis' => Enfasis::whereIn('codigo', array_values($enfasis))->pluck('nombre', 'codigo'),
            'enfasisPorExamen' => $enfasis,
            'empresaActual' => $this->paciente->es_independiente ? null : $this->paciente->empresa,
        ])->title('Nueva orden');
    }
}
