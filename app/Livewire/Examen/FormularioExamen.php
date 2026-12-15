<?php

namespace App\Livewire\Examen;

use App\Actions\Examenes\CancelarHistoria;
use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\TipoCampo;
use App\Domain\Plantillas\Widget;
use App\Enums\EstadoExamen;
use App\Models\Equipo;
use App\Models\Examen;
use App\Support\Examenes\CalculosHistoria;
use App\Support\Examenes\EncabezadoHistoria;
use App\Support\Examenes\ParametrosClinicos;
use App\Support\Examenes\RevisionRespuestas;
use App\Support\Examenes\UmbralesHistoria;
use App\Support\Examenes\WidgetsHistoria;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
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
 *
 * Los componentes propios de la plantilla (HC-F3-03) tienen su estado aparte de las respuestas: el audiómetro y los
 * umbrales. Al salir de cada umbral se vuelve a pintar el audiograma con los cálculos y las sugerencias; la
 * profesional confirma o cambia cada sugerencia (CLAUDE.md, regla 7).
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

    /** Audiómetro elegido (componente "equipo"). */
    public ?string $equipoId = null;

    /** @var array<string, array<int, array{db: string, modo: string}>> Umbrales de la pantalla (UmbralesHistoria). */
    public array $umbrales = [];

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

        if ($this->plantilla()->tiene(Widget::Equipo)) {
            $this->equipoId = $examen->equipo_id === null ? null : (string) $examen->equipo_id;
        }

        if ($this->plantilla()->tiene(Widget::Umbrales)) {
            $this->umbrales = UmbralesHistoria::formulario($examen, ParametrosClinicos::audiometria());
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

    /**
     * Los audiómetros activos, y el elegido aunque lo hayan desactivado después.
     *
     * @return Collection<int, Equipo>
     */
    #[Computed]
    public function equipos(): Collection
    {
        return Equipo::query()
            ->where(fn ($q) => $q->where('activo', true)->orWhere('id', $this->examen()->equipo_id))
            ->orderBy('nombre')
            ->get();
    }

    /** Guarda lo escrito. Lo llama el guardado automático y el botón «Guardar ahora». */
    public function guardar(): bool
    {
        if (! $this->sigueAbierta()) {
            return false;
        }

        try {
            ['examen' => $examen, 'errores' => $errores] = app(GuardarBorrador::class)($this->examen(), $this->respuestas, $this->revision, $this->widgets());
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

    /** Pone en los campos de un bloque lo que sugiere el sistema, y guarda. */
    public function aceptarSugerencias(string $seccion, int $bloque): bool
    {
        $sugerencias = $this->calculos()['sugerencias'];

        foreach ($this->plantilla()->secciones[$seccion]['bloques'][$bloque]['campos'] ?? [] as $campo) {
            $valor = $campo->sugerencia === null ? null : ($sugerencias[$campo->sugerencia->value]['valor'] ?? null);

            if ($valor !== null) {
                $this->respuestas[$campo->clave] = $valor;
            }
        }

        return $this->guardar();
    }

    public function cerrar(): bool
    {
        if (! $this->sigueAbierta()) {
            return false;
        }

        try {
            app(CerrarExamen::class)($this->examen(), $this->respuestas, $this->revision, $this->widgets());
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

    /** @return array{equipo_id: string|null, umbrales: array<string, array<int, array{db: string, modo: string}>>} */
    private function widgets(): array
    {
        return ['equipo_id' => $this->equipoId === '' ? null : $this->equipoId, 'umbrales' => $this->umbrales];
    }

    /**
     * Lo válido de los componentes, sus errores y, si hay umbrales, los cálculos con lo que sugiere cada regla.
     *
     * @return array{datos: array<string, mixed>, errores: array<string, list<string>>, calculos: array<string, mixed>|null, sugerencias: array<string, array{valor: string|null, detalle: string}>}
     */
    private function calculos(): array
    {
        $parametros = ParametrosClinicos::audiometria();
        [$datos, $errores] = WidgetsHistoria::validar($this->plantilla(), $this->examen(), $this->widgets(), $parametros);
        $errores += WidgetsHistoria::faltantes($this->plantilla(), $datos, $parametros);
        $resultado = $this->plantilla()->tiene(Widget::Umbrales)
            ? CalculosHistoria::de($this->examen(), $datos['umbrales'] ?? [], $parametros)
            : ['calculos' => null, 'sugerencias' => []];

        return ['datos' => $datos, 'errores' => $errores] + $resultado;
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
            $propio = $campo === 'equipo_id' || str_starts_with($campo, 'umbrales.');
            $this->addError($propio ? $campo : "respuestas.{$campo}", $mensajes[0]);
        }
    }

    public function render(): View
    {
        $calculos = $this->calculos();
        $pendientes = RevisionRespuestas::pendientes($this->plantilla(), $this->respuestas);

        foreach (WidgetsHistoria::pendientes($this->plantilla(), $calculos['errores']) as $seccion => $mensajes) {
            $pendientes[$seccion] += $mensajes;
        }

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
            'calculos' => $calculos['calculos'],
            'sugerencias' => $calculos['sugerencias'],
            'sugeridas' => array_map(fn (array $s) => $s['valor'], $calculos['sugerencias']),
            'parametros' => ParametrosClinicos::audiometria(),
            'umbralesValidos' => $calculos['datos']['umbrales'] ?? [],
        ])->title('Historia clínica');
    }
}
