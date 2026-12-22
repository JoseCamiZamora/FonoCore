<?php

namespace App\Livewire\Examen;

use App\Actions\Examenes\AgregarNotaAclaratoria;
use App\Domain\Plantillas\ResultadoCertificado;
use App\Domain\Plantillas\Widget;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Livewire\AbreHistorias;
use App\Models\Examen;
use App\Models\SugerenciaClinica;
use App\Support\Agenda\QueSigue;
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
 * Una nota aclaratoria puede corregir además el certificado (HC-F5-02).
 *
 * Justo después de cerrarla, su profesional ve qué sigue: el otro examen de la cita y la próxima (HC-F5-08).
 *
 * El examen se lee como propiedad ($this->examen) para que Livewire lo cargue una vez por petición.
 *
 * @property-read Examen $examen
 */
#[Layout('components.layouts.historia')]
class VerHistoria extends Component
{
    use AbreHistorias;

    #[Locked]
    public int $examenId;

    /** Se llegó aquí al cerrarla, no a consultarla. */
    #[Locked]
    public bool $recienCerrada = false;

    public string $motivo = '';

    public string $texto = '';

    public bool $corrigeCertificado = false;

    public string $certificadoResultado = '';

    public string $certificadoRestricciones = '';

    public function mount(Examen $examen): void
    {
        $this->authorize('verClinico', $examen);
        abort_if($examen->plantilla_id === null, 404); // Aún no se ha abierto.
        $this->examenId = $examen->id;
        $this->recienCerrada = session('recien_cerrada') === $examen->id && $examen->profesional_id === $this->profesional()?->id;
    }

    #[Computed]
    public function examen(): Examen
    {
        return Examen::with(['orden.paciente', 'tipoExamen', 'plantilla', 'profesional.usuario', 'notas.usuario', 'equipo', 'sugerencias', 'documentos.descargas.usuario'])->findOrFail($this->examenId);
    }

    /** Al marcar «También corrige el certificado», parte de lo que la empresa ve hoy. */
    public function updatedCorrigeCertificado(bool $corrige): void
    {
        if ($corrige && ContenidoCertificado::disponible($this->examen)) {
            $vigente = ContenidoCertificado::vigente($this->examen);
            $this->certificadoResultado = $vigente['resultado']->value;
            $this->certificadoRestricciones = (string) $vigente['restricciones'];
        }
    }

    public function agregarNota(): void
    {
        $this->authorize('anotar', $this->examen);
        $this->resetErrorBag();

        try {
            app(AgregarNotaAclaratoria::class)($this->examen, auth()->user() ?? abort(403), $this->motivo, $this->texto, $this->corrigeCertificado
                ? ['resultado' => $this->certificadoResultado, 'restricciones' => $this->certificadoRestricciones]
                : null);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError(match ($campo) {
                    'certificado_resultado' => 'certificadoResultado',
                    'certificado_restricciones' => 'certificadoRestricciones',
                    default => $campo,
                }, $mensajes[0]);
            }

            return;
        }

        $this->reset('motivo', 'texto', 'corrigeCertificado', 'certificadoResultado', 'certificadoRestricciones');
        unset($this->examen);
        session()->now('estado', 'Nota agregada.');
    }

    /** Vuelve a pedir los documentos que falten, por si la cola falló. */
    public function generarDocumentos(): void
    {
        $this->authorize('verClinico', $this->examen);
        GenerarDocumentosExamenJob::dispatch($this->examen);
        unset($this->examen);
        session()->now('estado', 'Se están generando los documentos que faltan.');
    }

    public function render(): View
    {
        $examen = $this->examen;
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
            'queSigue' => $this->recienCerrada ? QueSigue::despuesDe($examen) : null,
            'respuestas' => $examen->respuestas ?? [],
            'encabezado' => EncabezadoHistoria::de($examen),
            'parametros' => $parametros,
            'umbralesValidos' => $umbrales,
            'calculos' => $calculos,
            'sugeridas' => $sugeridas,
            'documentosPendientes' => DocumentosDeExamen::pendientes($examen),
            'llevaCertificado' => ContenidoCertificado::disponible($examen),
            'resultados' => ResultadoCertificado::cases(),
        ])->title('Historia clínica');
    }
}
