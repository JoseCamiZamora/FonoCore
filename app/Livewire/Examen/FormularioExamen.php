<?php

namespace App\Livewire\Examen;

use App\Actions\Examenes\CancelarHistoria;
use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\TipoCampo;
use App\Enums\EstadoExamen;
use App\Models\Examen;
use App\Support\Examenes\EncabezadoHistoria;
use App\Support\Examenes\RevisionRespuestas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Historia clínica abierta (HC-F3-01; maqueta aprobada el 14 de diciembre de 2026). Pinta las secciones de la
 * plantilla con la que se abrió el examen, una a la vez, y la de «Revisar y cerrar».
 *
 * Guarda sola cada cierto tiempo, al cambiar de sección y al salir (resources/js/app.js, "historiaClinica"). Los
 * métodos que guardan devuelven si se pudo: el navegador avisa que hay cambios sin guardar hasta que sea así.
 */
#[Layout('components.layouts.historia')]
class FormularioExamen extends Component
{
    public const REVISAR = 'revisar';

    #[Locked]
    public int $examenId;

    #[Locked]
    public int $revision = 0;

    /** @var array<string, mixed> Clave del campo => respuesta. */
    public array $respuestas = [];

    #[Url(except: '')]
    public string $seccion = '';

    public string $motivoCancelacion = '';

    public function mount(Examen $examen): void
    {
        $this->authorize('verClinico', $examen);
        $this->examenId = $examen->id;

        if ($examen->estado !== EstadoExamen::EnProceso || auth()->user()?->can('diligenciar', $examen) !== true) {
            $this->redirectRoute('hc.ver', $examen, navigate: true);

            return;
        }

        $this->revision = $examen->revision;
        $this->respuestas = $examen->respuestas ?? [];

        // Las listas deben existir para que las casillas y las filas se enlacen bien.
        foreach ($this->plantilla()->campos as $campo) {
            if (in_array($campo->tipo, [TipoCampo::Casillas, TipoCampo::Filas], true)) {
                $this->respuestas[$campo->clave] ??= [];
            }
        }

        if (! $this->existe($this->seccion)) {
            $this->seccion = (string) array_key_first($this->plantilla()->secciones);
        }
    }

    #[Computed]
    public function examen(): Examen
    {
        return Examen::with(['orden.paciente', 'tipoExamen', 'plantilla', 'profesional.usuario'])->findOrFail($this->examenId);
    }

    #[Computed]
    public function plantilla(): Plantilla
    {
        return $this->examen()->plantilla?->plantilla() ?? abort(404);
    }

    /** Guarda lo escrito. Lo llama el guardado automático y el botón «Guardar ahora». */
    public function guardar(): bool
    {
        if (! $this->sigueAbierta()) {
            return false;
        }

        try {
            ['examen' => $examen, 'errores' => $errores] = app(GuardarBorrador::class)($this->examen(), $this->respuestas, $this->revision);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return false;
        }

        $this->revision = $examen->revision;
        unset($this->examen, $this->plantilla);
        $this->mostrarErrores($errores);

        return true;
    }

    public function irA(string $seccion): bool
    {
        if (! $this->guardar()) {
            return false;
        }

        if ($this->existe($seccion)) {
            $this->seccion = $seccion;
        }

        return true;
    }

    public function agregarFila(string $clave): bool
    {
        $campo = $this->plantilla()->campos[$clave] ?? null;

        if ($campo?->tipo === TipoCampo::Filas && count((array) ($this->respuestas[$clave] ?? [])) < $campo->maximoDeFilas()) {
            $this->respuestas[$clave][] = [];
        }

        return true;
    }

    public function quitarFila(string $clave, int $fila): bool
    {
        if (($this->plantilla()->campos[$clave] ?? null)?->tipo === TipoCampo::Filas && is_array($this->respuestas[$clave] ?? null)) {
            unset($this->respuestas[$clave][$fila]);
            $this->respuestas[$clave] = array_values($this->respuestas[$clave]);
        }

        return $this->guardar();
    }

    public function cerrar(): bool
    {
        if (! $this->sigueAbierta()) {
            return false;
        }

        try {
            app(CerrarExamen::class)($this->examen(), $this->respuestas, $this->revision);
        } catch (ValidationException $e) {
            $errores = $e->errors();
            isset($errores['examen']) ? $this->setErrorBag($e->validator->errors()) : $this->mostrarErrores($errores);

            return false;
        }

        session()->flash('estado', 'Historia cerrada. Desde ahora solo admite notas aclaratorias.');
        $this->redirectRoute('hc.ver', $this->examenId, navigate: true);

        return true;
    }

    public function cancelarHistoria(): void
    {
        if (! $this->sigueAbierta()) {
            return;
        }

        try {
            app(CancelarHistoria::class)($this->examen(), $this->motivoCancelacion);
        } catch (ValidationException $e) {
            $this->addError('motivoCancelacion', $e->validator->errors()->first());

            return;
        }

        session()->flash('estado', 'Historia cancelada. Lo que se escribió se puede consultar en «Ver historia».');
        $this->redirectRoute('agenda.index', navigate: true);
    }

    private function existe(string $seccion): bool
    {
        return $seccion === self::REVISAR || isset($this->plantilla()->secciones[$seccion]);
    }

    /** Si la cerraron o la cancelaron desde otra ventana se dice por qué, en vez de mostrar un error de permiso. */
    private function sigueAbierta(): bool
    {
        $examen = $this->examen();
        $this->resetErrorBag();

        if ($examen->estado !== EstadoExamen::EnProceso) {
            $this->authorize('verClinico', $examen);
            $this->addError('examen', "Esta historia ya no se puede modificar: está en estado {$examen->estado->etiqueta()}.");

            return false;
        }

        $this->authorize('diligenciar', $examen);

        return true;
    }

    /** @param  array<string, list<string>>  $errores */
    private function mostrarErrores(array $errores): void
    {
        $this->resetErrorBag();

        foreach ($errores as $campo => $mensajes) {
            $this->addError("respuestas.{$campo}", $mensajes[0]);
        }
    }

    public function render(): View
    {
        $pendientes = RevisionRespuestas::pendientes($this->plantilla(), $this->respuestas);
        $claves = [...array_keys($this->plantilla()->secciones), self::REVISAR];
        $actual = (int) array_search($this->seccion, $claves, true);

        return view('livewire.examen.formulario-examen', [
            'pendientes' => $pendientes,
            'porResponder' => array_sum(array_map('count', $pendientes)),
            'titulos' => array_map(fn (array $s) => $s['titulo'], $this->plantilla()->secciones) + [self::REVISAR => 'Revisar y cerrar'],
            'numero' => $actual + 1,
            'anterior' => $claves[$actual - 1] ?? null,
            'siguiente' => $claves[$actual + 1] ?? null,
            'encabezado' => EncabezadoHistoria::de($this->examen()),
        ])->title('Historia clínica');
    }
}
