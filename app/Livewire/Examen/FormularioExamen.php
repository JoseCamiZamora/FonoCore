<?php

namespace App\Livewire\Examen;

use App\Actions\Examenes\CancelarHistoria;
use App\Actions\Examenes\CerrarExamen;
use App\Actions\Examenes\GuardarBorrador;
use App\Actions\Examenes\TraerHistoriaAnterior;
use App\Actions\Ordenes\ActualizarDatosLaborales;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\TipoCampo;
use App\Domain\Plantillas\Widget;
use App\Enums\EstadoExamen;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\Recomendacion;
use App\Models\Catalogos\Remision;
use App\Models\Catalogos\Turno;
use App\Models\Equipo;
use App\Models\EquivalenciaCie;
use App\Models\Examen;
use App\Support\Examenes\BuscadorCie;
use App\Support\Examenes\CalculosHistoria;
use App\Support\Examenes\DiagnosticosHistoria;
use App\Support\Examenes\EncabezadoHistoria;
use App\Support\Examenes\HistoriaAnterior;
use App\Support\Examenes\ParametrosClinicos;
use App\Support\Examenes\RecomendacionesHistoria;
use App\Support\Examenes\RemisionesHistoria;
use App\Support\Examenes\RevisionRespuestas;
use App\Support\Examenes\UmbralesHistoria;
use App\Support\Examenes\Vhi10Historia;
use App\Support\Examenes\WidgetsHistoria;
use App\Support\Ordenes\DatosOrden;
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
 *
 * Los diagnósticos y las recomendaciones (HC-F3-04) también van aparte. Al elegir una CIE-10 se propone su CIE-11 si
 * hay una equivalencia propia (EquivalenciaCie). Los datos laborales de la orden se corrigen en una ventana.
 *
 * En Voz (HC-F4-01), el VHI-10 recalcula en cada respuesta y las remisiones llevan su motivo.
 *
 * Para agilizar la consulta (HC-F5-08): trae los antecedentes de la última historia cerrada, que quedan por confirmar;
 * marca como Normal lo que sigue sin responder de un bloque de hallazgos, y ofrece las frases guardadas (ConFrases).
 *
 * El examen y la plantilla se leen como propiedad ($this->examen), no como método: así Livewire los carga una vez
 * por petición. Llamados como método se consultaban de nuevo cada vez (183 consultas al abrir una historia;
 * revisión general del 18 de diciembre de 2026). Lo que cambia el examen los suelta con unset().
 *
 * @property-read Examen $examen
 * @property-read Plantilla $plantilla
 * @property-read Examen|null $historiaAnterior
 * @property-read Examen|null $historiaTraida
 */
#[Layout('components.layouts.historia')]
class FormularioExamen extends Component
{
    use ConFrases;

    public const REVISAR = 'revisar';

    #[Locked]
    public int $examenId;

    #[Locked]
    public int $revision = 0;

    /** @var array<string, mixed> Clave del campo => respuesta. */
    public array $respuestas = [];

    /** @var list<string> Claves de lo traído de la historia anterior que falta confirmar. */
    #[Locked]
    public array $porConfirmar = [];

    /** @var array{bloque: string, claves: list<string>}|null Lo último que marcó «Marcar los demás como Normal», para deshacerlo. */
    #[Locked]
    public ?array $normalesMarcados = null;

    /** @var array<string, mixed> Las respuestas como estaban al empezar la petición (confirmarLoCambiado). */
    private array $antesDeCambiar = [];

    #[Url(except: '')]
    public string $seccion = '';

    public string $motivoCancelacion = '';

    /** Audiómetro elegido (componente "equipo"). */
    public ?string $equipoId = null;

    /** @var array<string, array<int, array{db: string, modo: string}>> Umbrales de la pantalla (UmbralesHistoria). */
    public array $umbrales = [];

    /** @var list<array{cie11_id: string, cie10_id: string, tipo: string, origen: string, observaciones: string}> Diagnósticos de la pantalla; el primero es el principal. */
    public array $diagnosticos = [];

    /** @var array<int, array{cie11?: string, cie10?: string}> Lo que se escribe para buscar cada código. */
    public array $busquedaCie = [];

    /** @var array<int, bool> Filas cuya CIE-11 salió de una equivalencia al elegir la CIE-10. */
    public array $cie11Propuesta = [];

    /** @var list<string> Recomendaciones marcadas (ids). */
    public array $recomendacionesElegidas = [];

    /** @var array<int, string> VHI-10: pregunta (1 a 10) => puntaje, o '' sin responder. */
    public array $vhi10 = [];

    /** @var array<int, array{marcada: bool, destino: string, motivo: string}> Remisiones del catálogo: id => marcada, a quién y motivo. */
    public array $remisiones = [];

    public bool $mostrarDatosLaborales = false;

    /** @var array<string, string> */
    public array $laborales = [];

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
        $this->porConfirmar = $examen->por_confirmar ?? [];

        // Las listas deben existir para que las casillas y las filas se enlacen bien.
        foreach ($this->plantilla->campos as $campo) {
            if (in_array($campo->tipo, [TipoCampo::Casillas, TipoCampo::Filas], true)) {
                $this->respuestas[$campo->clave] ??= [];
            }
        }

        if ($this->plantilla->tiene(Widget::Equipo)) {
            $this->equipoId = $examen->equipo_id === null ? null : (string) $examen->equipo_id;
        }

        if ($this->plantilla->tiene(Widget::Umbrales)) {
            $this->umbrales = UmbralesHistoria::formulario($examen, ParametrosClinicos::audiometria());
        }

        if ($this->plantilla->tiene(Widget::Diagnostico)) {
            $this->diagnosticos = DiagnosticosHistoria::formulario($examen);
        }

        if ($this->plantilla->tiene(Widget::Recomendaciones)) {
            $this->recomendacionesElegidas = RecomendacionesHistoria::formulario($examen);
        }

        if ($this->plantilla->tiene(Widget::Vhi10)) {
            $this->vhi10 = Vhi10Historia::formulario($examen);
        }

        if ($this->plantilla->tiene(Widget::Remisiones)) {
            $this->remisiones = RemisionesHistoria::formulario($examen);
        }

        if (! $this->existe($this->seccion)) {
            $this->seccion = (string) array_key_first($this->plantilla->secciones);
        }
    }

    public function hydrate(): void
    {
        $this->antesDeCambiar = $this->respuestas;
    }

    #[Computed]
    public function examen(): Examen
    {
        return Examen::with(['orden.paciente', 'tipoExamen', 'plantilla', 'profesional.usuario'])->findOrFail($this->examenId);
    }

    #[Computed]
    public function plantilla(): Plantilla
    {
        return $this->examen->plantilla?->plantilla() ?? abort(404);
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
            ->where(fn ($q) => $q->where('activo', true)->orWhere('id', $this->examen->equipo_id))
            ->orderBy('nombre')
            ->get();
    }

    /** La última historia cerrada, si tiene algo que traer a lo que aquí está sin responder. */
    #[Computed]
    public function historiaAnterior(): ?Examen
    {
        $anterior = HistoriaAnterior::de($this->examen);

        return $anterior !== null && HistoriaAnterior::disponibles($this->plantilla, $this->respuestas, $anterior) !== [] ? $anterior : null;
    }

    /** La historia de la que ya se trajo. */
    #[Computed]
    public function historiaTraida(): ?Examen
    {
        return $this->examen->traido_de_id === null ? null : Examen::withCount('notas')->find($this->examen->traido_de_id);
    }

    /** Al corregir un dato se quita su error, sin esperar a que se guarde. Si sigue mal, vuelve al guardar. */
    public function updated(string $propiedad): void
    {
        $this->resetErrorBag($propiedad === 'equipoId' ? 'equipo_id' : (string) preg_replace('/\A(umbrales\.\w+\.\d+|remisiones\.\d+)\..+\z/', '$1', $propiedad));
        $this->confirmarLoCambiado();
    }

    /** Guarda lo escrito. Lo llama el guardado automático y el botón «Guardar ahora». */
    public function guardar(): bool
    {
        if (! $this->sigueAbierta()) {
            return false;
        }

        try {
            ['examen' => $examen, 'errores' => $errores] = app(GuardarBorrador::class)($this->examen, $this->respuestas, $this->revision, $this->widgets(), $this->porConfirmar);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return false;
        }

        $this->revision = $examen->revision;
        $this->porConfirmar = $examen->por_confirmar ?? [];
        unset($this->examen, $this->plantilla, $this->historiaAnterior, $this->historiaTraida);
        $this->mostrarErrores($errores);

        return true;
    }

    /**
     * Guarda y sale sin cerrar, para completar la historia cuando se tengan los datos (decisión del 16 de diciembre de
     * 2026). Queda En proceso y se retoma con «Continuar». Si un dato no es válido no se guarda, así que no sale.
     */
    public function seguirDespues(): bool
    {
        if (! $this->guardar()) {
            return false;
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            $this->addError('examen', 'Se guardó todo menos un dato que no es válido. Corríjalo para salir: '.$this->getErrorBag()->first());

            return true;
        }

        session()->flash('estado', 'Historia guardada sin cerrar. Para completarla, pulse «Continuar».');
        $this->redirectRoute('agenda.pendientes', ['pestana' => 'en_proceso'], navigate: true);

        return true;
    }

    public function irA(string $seccion): bool
    {
        if (! $this->guardar()) {
            return false;
        }

        if ($this->existe($seccion)) {
            $this->seccion = $seccion;
            $this->normalesMarcados = null;
            $this->frasesEn = null;
        }

        return true;
    }

    public function agregarFila(string $clave): bool
    {
        $campo = $this->plantilla->campos[$clave] ?? null;

        if ($campo?->tipo === TipoCampo::Filas && count((array) ($this->respuestas[$clave] ?? [])) < $campo->maximoDeFilas()) {
            $this->respuestas[$clave][] = [];
        }

        return true;
    }

    public function quitarFila(string $clave, int $fila): bool
    {
        if (($this->plantilla->campos[$clave] ?? null)?->tipo === TipoCampo::Filas && is_array($this->respuestas[$clave] ?? null)) {
            unset($this->respuestas[$clave][$fila]);
            $this->respuestas[$clave] = array_values($this->respuestas[$clave]);
        }

        return $this->guardar();
    }

    /** @return Collection<int, Recomendacion> */
    #[Computed]
    public function recomendacionesDisponibles(): Collection
    {
        return RecomendacionesHistoria::disponibles($this->examen);
    }

    /** @return Collection<int, Remision> */
    #[Computed]
    public function remisionesDisponibles(): Collection
    {
        return RemisionesHistoria::disponibles($this->examen);
    }

    public function agregarDiagnostico(): bool
    {
        if (count($this->diagnosticos) < (int) config('clinico.diagnosticos_maximo')) {
            $this->diagnosticos[] = DiagnosticosHistoria::filaVacia();
        }

        return true;
    }

    public function quitarDiagnostico(int $fila): bool
    {
        if ($fila > 0 && isset($this->diagnosticos[$fila])) {
            unset($this->diagnosticos[$fila]);
            $this->diagnosticos = array_values($this->diagnosticos);
            $this->busquedaCie = [];
            $this->cie11Propuesta = [];
        }

        return $this->guardar();
    }

    /**
     * Elige un código de la búsqueda. Al elegir una CIE-10, si la fila no tiene CIE-11 y hay una equivalencia
     * propia, se propone su CIE-11 (decisión del 14 de diciembre de 2026); la profesional la puede cambiar.
     */
    public function elegirCie(int $fila, string $catalogo, int $id): bool
    {
        if (! isset($this->diagnosticos[$fila]) || ! in_array($catalogo, ['cie11', 'cie10'], true)) {
            return true;
        }

        $this->diagnosticos[$fila]["{$catalogo}_id"] = (string) $id;
        unset($this->busquedaCie[$fila][$catalogo]);

        if ($catalogo === 'cie11') {
            unset($this->cie11Propuesta[$fila]);
        } elseif ($this->diagnosticos[$fila]['cie11_id'] === '' && ($propuesta = EquivalenciaCie::propuestaPara($id)) !== null) {
            $this->diagnosticos[$fila]['cie11_id'] = (string) $propuesta;
            $this->cie11Propuesta[$fila] = true;
        }

        return $this->guardar();
    }

    public function quitarCie(int $fila, string $catalogo): bool
    {
        if (isset($this->diagnosticos[$fila]) && in_array($catalogo, ['cie11', 'cie10'], true)) {
            $this->diagnosticos[$fila]["{$catalogo}_id"] = '';

            if ($catalogo === 'cie11') {
                unset($this->cie11Propuesta[$fila]);
            }
        }

        return $this->guardar();
    }

    public function abrirDatosLaborales(): void
    {
        $orden = $this->examen->orden;
        $this->laborales = array_map(fn ($v) => (string) $v, $orden->only(DatosOrden::LABORALES));
        $this->resetValidation();
        $this->mostrarDatosLaborales = true;
    }

    public function guardarDatosLaborales(): void
    {
        if (! $this->sigueAbierta()) {
            return;
        }

        try {
            app(ActualizarDatosLaborales::class)($this->examen->orden, $this->laborales);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError("laborales.{$campo}", $mensajes[0]);
            }

            return;
        }

        unset($this->examen);
        $this->mostrarDatosLaborales = false;
        session()->now('estado', 'Datos laborales actualizados.');
    }

    /** Pone en los campos de un bloque lo que sugiere el sistema, y guarda. */
    public function aceptarSugerencias(string $seccion, int $bloque): bool
    {
        $sugerencias = $this->calculos()['sugerencias'];

        foreach ($this->plantilla->secciones[$seccion]['bloques'][$bloque]['campos'] ?? [] as $campo) {
            $valor = $campo->sugerencia === null ? null : ($sugerencias[$campo->sugerencia->value]['valor'] ?? null);

            if ($valor !== null) {
                $this->respuestas[$campo->clave] = $valor;
            }
        }

        return $this->guardar();
    }

    /**
     * Marca Negativo en los antecedentes de la sección que siguen sin responder, y guarda (decisión del 16 de
     * diciembre de 2026). Nunca cambia lo que la profesional ya respondió.
     */
    public function marcarNegativos(string $seccion): bool
    {
        if (! isset($this->plantilla->secciones[$seccion])) {
            return true;
        }

        foreach ($this->plantilla->camposDe($seccion) as $campo) {
            if ($campo->esAntecedente() && $this->sinResponder($campo->clave)) {
                $this->respuestas[$campo->clave] = 'negativo';
            }
        }

        return $this->guardar();
    }

    /**
     * Marca Normal en los hallazgos de un bloque que siguen sin responder (otoscopia, órganos), y guarda. Nunca cambia
     * lo que la profesional ya respondió. Se puede deshacer hasta cambiar de sección.
     */
    public function marcarNormales(string $seccion, int $bloque): bool
    {
        $claves = [];

        foreach ($this->plantilla->secciones[$seccion]['bloques'][$bloque]['campos'] ?? [] as $campo) {
            if ($campo->esHallazgo() && $this->sinResponder($campo->clave)) {
                $this->respuestas[$campo->clave] = 'normal';
                $claves[] = $campo->clave;
            }
        }

        if ($claves !== []) {
            $this->normalesMarcados = ['bloque' => "{$seccion}.{$bloque}", 'claves' => $claves];
        }

        return $this->guardar();
    }

    /** Quita los Normal que puso el botón, salvo los que la profesional cambió después. */
    public function deshacerNormales(): bool
    {
        foreach ($this->normalesMarcados['claves'] ?? [] as $clave) {
            if (($this->respuestas[$clave] ?? null) === 'normal') {
                unset($this->respuestas[$clave]);
            }
        }

        $this->normalesMarcados = null;

        return $this->guardar();
    }

    /** Trae los antecedentes y trabajos de la última historia cerrada, por confirmar (decisión del 22 de diciembre de 2026). */
    public function traerHistoriaAnterior(): bool
    {
        // Primero se guarda lo escrito: solo se llena lo que esté sin responder.
        if (! $this->guardar()) {
            return false;
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            $this->addError('examen', 'Corrija primero el dato que no es válido: '.$this->getErrorBag()->first());

            return true;
        }

        try {
            $examen = app(TraerHistoriaAnterior::class)($this->examen, $this->revision);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return false;
        }

        foreach ($examen->por_confirmar ?? [] as $clave) {
            $this->respuestas[$clave] = $examen->respuestas[$clave];
        }

        $this->porConfirmar = $examen->por_confirmar ?? [];
        $this->revision = $examen->revision;
        unset($this->examen, $this->plantilla, $this->historiaAnterior, $this->historiaTraida);

        return true;
    }

    /** La profesional confirmó una respuesta traída, tal como está. */
    public function confirmar(string $clave): bool
    {
        $this->porConfirmar = array_values(array_diff($this->porConfirmar, [$clave]));

        return $this->guardar();
    }

    /** Confirma juntos los antecedentes en Negativo de un bloque. Los positivos se confirman uno por uno. */
    public function confirmarNegativos(string $seccion, int $bloque): bool
    {
        foreach ($this->plantilla->secciones[$seccion]['bloques'][$bloque]['campos'] ?? [] as $campo) {
            if ($campo->esAntecedente() && ($this->respuestas[$campo->clave] ?? null) === 'negativo') {
                $this->porConfirmar = array_values(array_diff($this->porConfirmar, [$campo->clave]));
            }
        }

        return $this->guardar();
    }

    /** Deja sin responder lo traído que falta confirmar. Lo ya confirmado se queda. */
    public function quitarLoTraido(): bool
    {
        foreach ($this->porConfirmar as $clave) {
            $lista = in_array(($this->plantilla->campos[$clave] ?? null)?->tipo, [TipoCampo::Casillas, TipoCampo::Filas], true);

            if ($lista) {
                $this->respuestas[$clave] = [];
            } else {
                unset($this->respuestas[$clave]);
            }
        }

        $this->porConfirmar = [];

        return $this->guardar();
    }

    public function cerrar(): bool
    {
        if (! $this->sigueAbierta()) {
            return false;
        }

        try {
            app(CerrarExamen::class)($this->examen, $this->respuestas, $this->revision, $this->widgets(), $this->porConfirmar);
        } catch (ValidationException $e) {
            $errores = $e->errors();
            isset($errores['examen']) ? $this->setErrorBag($e->validator->errors()) : $this->mostrarErrores($errores);

            return false;
        }

        session()->flash('recien_cerrada', $this->examenId);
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
            app(CancelarHistoria::class)($this->examen, $this->motivoCancelacion);
        } catch (ValidationException $e) {
            $this->addError('motivoCancelacion', $e->validator->errors()->first());

            return;
        }

        session()->flash('estado', 'Historia cancelada. Lo que se escribió se puede consultar en «Ver historia».');
        $this->redirectRoute('agenda.index', navigate: true);
    }

    /** @return array<string, mixed> Lo que va a WidgetsHistoria */
    private function widgets(): array
    {
        return [
            'equipo_id' => $this->equipoId === '' ? null : $this->equipoId,
            'umbrales' => $this->umbrales,
            'diagnosticos' => $this->diagnosticos,
            'recomendaciones' => $this->recomendacionesElegidas,
            'vhi10' => $this->vhi10,
            'remisiones' => $this->remisiones,
        ];
    }

    /**
     * Los códigos elegidos y los resultados de lo que se está buscando, por fila.
     *
     * @return array{elegidos: array<string, array<int, Cie11|Cie10>>, resultados: array<int, array<string, Collection<int, Cie10>|Collection<int, Cie11>>>}
     */
    private function codigosCie(): array
    {
        $ids = fn (string $campo) => array_values(array_filter(array_map(fn (array $f) => (int) $f[$campo], $this->diagnosticos)));
        $resultados = [];

        foreach ($this->busquedaCie as $fila => $textos) {
            foreach (['cie11' => Cie11::class, 'cie10' => Cie10::class] as $catalogo => $modelo) {
                if (trim((string) ($textos[$catalogo] ?? '')) !== '') {
                    $resultados[$fila][$catalogo] = BuscadorCie::buscar($modelo, (string) $textos[$catalogo]);
                }
            }
        }

        return [
            'elegidos' => [
                'cie11' => Cie11::whereKey($ids('cie11_id'))->get()->keyBy('id')->all(),
                'cie10' => Cie10::whereKey($ids('cie10_id'))->get()->keyBy('id')->all(),
            ],
            'resultados' => $resultados,
        ];
    }

    /**
     * Lo válido de los componentes, sus errores y, si hay umbrales o VHI-10, los cálculos con lo que sugiere cada regla.
     *
     * @return array{datos: array<string, mixed>, errores: array<string, list<string>>, calculos: array<string, mixed>|null, sugerencias: array<string, array{valor: string|null, detalle: string}>}
     */
    private function calculos(): array
    {
        $parametros = ParametrosClinicos::audiometria();
        [$datos, $errores] = WidgetsHistoria::validar($this->plantilla, $this->examen, $this->widgets(), $parametros);
        $errores += WidgetsHistoria::faltantes($this->plantilla, $datos, $parametros, $this->examen);
        $resultado = CalculosHistoria::para($this->plantilla, $this->examen, $datos);

        return ['datos' => $datos, 'errores' => $errores] + $resultado;
    }

    private function sinResponder(string $clave): bool
    {
        return in_array($this->respuestas[$clave] ?? null, [null, ''], true);
    }

    /**
     * Cambiar una respuesta traída también la confirma. En los trabajos anteriores no: corregir una fila no dice nada de
     * las demás, así que esos se confirman con su botón.
     */
    private function confirmarLoCambiado(): void
    {
        $this->porConfirmar = array_values(array_filter($this->porConfirmar, fn (string $clave) => ($this->plantilla->campos[$clave] ?? null)?->tipo === TipoCampo::Filas
            || ($this->antesDeCambiar[$clave] ?? null) === ($this->respuestas[$clave] ?? null)));
    }

    private function existe(string $seccion): bool
    {
        return $seccion === self::REVISAR || isset($this->plantilla->secciones[$seccion]);
    }

    /** Si la cerraron o la cancelaron desde otra ventana se dice por qué, en vez de mostrar un error de permiso. */
    private function sigueAbierta(): bool
    {
        $examen = $this->examen;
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
            $this->addError(WidgetsHistoria::esPropia($campo) ? $campo : "respuestas.{$campo}", $mensajes[0]);
        }
    }

    public function render(): View
    {
        $calculos = $this->calculos();
        $pendientes = RevisionRespuestas::pendientes($this->plantilla, $this->respuestas);

        foreach (WidgetsHistoria::pendientes($this->plantilla, $calculos['errores']) as $seccion => $mensajes) {
            $pendientes[$seccion] += $mensajes;
        }

        $porConfirmar = HistoriaAnterior::porConfirmar($this->plantilla, $this->porConfirmar, $this->respuestas);

        foreach (HistoriaAnterior::faltanConfirmar($this->plantilla, $porConfirmar) as $clave => $mensajes) {
            foreach (array_keys($this->plantilla->secciones) as $seccion) {
                if (in_array($this->plantilla->campos[$clave], $this->plantilla->camposDe($seccion), true)) {
                    $pendientes[$seccion] += [$clave => $mensajes[0]];
                }
            }
        }

        $claves = [...array_keys($this->plantilla->secciones), self::REVISAR];
        $actual = (int) array_search($this->seccion, $claves, true);

        return view('livewire.examen.formulario-examen', [
            'pendientes' => $pendientes,
            'porConfirmarVigentes' => $porConfirmar,
            'porResponder' => array_sum(array_map('count', $pendientes)),
            'titulos' => array_map(fn (array $s) => $s['titulo'], $this->plantilla->secciones) + [self::REVISAR => 'Revisar y cerrar'],
            'numero' => $actual + 1,
            'anterior' => $claves[$actual - 1] ?? null,
            'siguiente' => $claves[$actual + 1] ?? null,
            'encabezado' => EncabezadoHistoria::de($this->examen),
            'calculos' => $calculos['calculos'],
            'sugerencias' => $calculos['sugerencias'],
            'sugeridas' => array_map(fn (array $s) => $s['valor'], $calculos['sugerencias']),
            'parametros' => ParametrosClinicos::audiometria(),
            'umbralesValidos' => $calculos['datos']['umbrales'] ?? [],
            'cie' => $this->plantilla->tiene(Widget::Diagnostico) ? $this->codigosCie() : ['elegidos' => ['cie11' => [], 'cie10' => []], 'resultados' => []],
            'pideCie10' => DiagnosticosHistoria::pideCie10($this->examen),
            'catalogosLaborales' => $this->mostrarDatosLaborales ? [
                'turnos' => Turno::query()->where(fn ($q) => $q->where('activo', true)->orWhere('id', $this->examen->orden->turno_id))->orderBy('orden')->pluck('nombre', 'id'),
                'rangos' => RangoSalarial::query()->where(fn ($q) => $q->where('activo', true)->orWhere('id', $this->examen->orden->rango_salarial_id))->orderBy('orden')->pluck('nombre', 'id'),
                'fuentes' => FuenteExposicion::query()->where(fn ($q) => $q->where('activo', true)->orWhere('id', $this->examen->orden->fuente_exposicion_id))->orderBy('orden')->pluck('nombre', 'id'),
            ] : null,
        ])->title('Historia clínica');
    }
}
