<?php

namespace App\Livewire\Examen;

use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Domain\Plantillas\Widget;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Models\Examen;
use App\Models\SugerenciaClinica;
use App\Support\Documentos\ContenidoCertificado;
use App\Support\Documentos\DocumentosDeExamen;
use App\Support\Examenes\CalculosHistoria;
use App\Support\Examenes\EncabezadoHistoria;
use App\Support\Examenes\ParametrosClinicos;
use App\Support\Examenes\UmbralesHistoria;
use App\Support\Examenes\Vhi10Historia;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Historia clínica en solo lectura (HC-F3-01), con la plantilla con la que se diligenció. Si está cerrada,
 * muestra sus notas aclaratorias y permite agregar otra (ExamenPolicy::anotar).
 *
 * Una cerrada muestra los cálculos y las sugerencias como quedaron al cerrar (HC-F3-03); una sin cerrar, como
 * salen hoy con los umbrales guardados.
 *
 * De una cerrada se descargan la historia en PDF y el certificado de la empresa (HC-F5-01), que se generan en cola.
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
        return Examen::with(['orden.paciente', 'tipoExamen', 'plantilla', 'profesional.usuario', 'notas.usuario', 'equipo', 'sugerencias', 'documentos'])->findOrFail($this->examenId);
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

    /** Vuelve a pedir los documentos que falten, por si la cola falló. */
    public function generarDocumentos(): void
    {
        $this->authorize('verClinico', $this->examen());
        GenerarDocumentosExamenJob::dispatch($this->examen());
        unset($this->examen);
        session()->now('estado', 'Se están generando los documentos que faltan.');
    }

    public function render(): View
    {
        $examen = $this->examen();
        $plantilla = $examen->plantilla?->plantilla() ?? abort(404);
        $parametros = ParametrosClinicos::audiometria();
        $umbrales = $plantilla->tiene(Widget::Umbrales) ? UmbralesHistoria::deExamen($examen) : [];
        $calculos = $examen->calculos;
        $sugeridas = $examen->sugerencias->mapWithKeys(fn (SugerenciaClinica $s) => [$s->regla => $s->sugerido])->all();

        if ($calculos === null) {
            $actuales = CalculosHistoria::para($plantilla, $examen, ['umbrales' => $umbrales, 'vhi10' => Vhi10Historia::deExamen($examen)]);
            $calculos = $actuales['calculos'];
            $sugeridas = array_map(fn (array $s) => $s['valor'], $actuales['sugerencias']);
        }

        return view('livewire.examen.ver-historia', [
            'plantilla' => $plantilla,
            'respuestas' => $examen->respuestas ?? [],
            'encabezado' => EncabezadoHistoria::de($examen),
            'parametros' => $parametros,
            'umbralesValidos' => $umbrales,
            'calculos' => $calculos,
            'sugeridas' => $sugeridas,
            'documentosPendientes' => DocumentosDeExamen::pendientes($examen),
            'llevaCertificado' => ContenidoCertificado::disponible($examen),
        ])->title('Historia clínica');
    }
}
