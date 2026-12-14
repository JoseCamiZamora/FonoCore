<?php

namespace App\Livewire\Examen;

use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Models\Examen;
use App\Support\Examenes\EncabezadoHistoria;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Historia clínica en solo lectura (HC-F3-01), con la plantilla con la que se diligenció. Si está cerrada,
 * muestra sus notas aclaratorias y permite agregar otra (ExamenPolicy::anotar).
 */
#[Layout('components.layouts.historia')]
class VerHistoria extends Component
{
    #[Locked]
    public int $examenId;

    public string $motivo = '';

    public string $texto = '';

    public function mount(Examen $examen): void
    {
        $this->authorize('verClinico', $examen);
        abort_if($examen->plantilla_id === null, 404); // Aún no se ha abierto.
        $this->examenId = $examen->id;
    }

    #[Computed]
    public function examen(): Examen
    {
        return Examen::with(['orden.paciente', 'tipoExamen', 'plantilla', 'profesional.usuario', 'notas.usuario'])->findOrFail($this->examenId);
    }

    public function agregarNota(): void
    {
        $this->authorize('anotar', $this->examen());
        $this->resetErrorBag();

        try {
            app(AgregarNotaAclaratoria::class)($this->examen(), auth()->user() ?? abort(403), $this->motivo, $this->texto);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $this->reset('motivo', 'texto');
        unset($this->examen);
        session()->now('estado', 'Nota agregada.');
    }

    public function render(): View
    {
        return view('livewire.examen.ver-historia', [
            'plantilla' => $this->examen()->plantilla?->plantilla() ?? abort(404),
            'respuestas' => $this->examen()->respuestas ?? [],
            'encabezado' => EncabezadoHistoria::de($this->examen()),
        ])->title('Historia clínica');
    }
}
