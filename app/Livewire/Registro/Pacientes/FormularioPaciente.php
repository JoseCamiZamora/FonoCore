<?php

namespace App\Livewire\Registro\Pacientes;

use App\Enums\Zona;
use App\Livewire\Forms\PacienteForm;
use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\Catalogo;
use App\Models\Catalogos\CatalogoOficial;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\EstadoCivil;
use App\Models\Catalogos\GrupoEtnico;
use App\Models\Catalogos\IdentidadGenero;
use App\Models\Catalogos\NivelEducativo;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoDocumento;
use App\Models\Consentimiento;
use App\Models\Paciente;
use App\Support\Pacientes\DatosPaciente;
use App\Support\Pacientes\Edad;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Registrar o editar un paciente (HC-F1-04).
 *
 * Al registrar, primero se busca por tipo y número de documento: si el paciente existe se abre su ficha
 * en vez de crear otro (sin duplicados). La edad se calcula en el servidor al escribir la fecha.
 * La foto llega desde la cámara web (Alpine + getUserMedia) o como archivo.
 */
class FormularioPaciente extends Component
{
    use WithFileUploads;

    public PacienteForm $form;

    /** "documento" (búsqueda previa, solo al registrar) o "datos" (formulario completo). */
    #[Locked]
    public string $paso = 'documento';

    /** Paciente con el mismo número y otro tipo de documento (posible error al elegir el tipo). */
    #[Locked]
    public ?int $mismoNumeroId = null;

    /** Pestaña de la ficha: "datos" o "ordenes" (HC-F1-05). Va en la URL para volver a ella. */
    #[Url]
    public string $seccion = 'datos';

    public ?TemporaryUploadedFile $foto = null;

    public ?TemporaryUploadedFile $certificado = null;

    public function mount(?Paciente $paciente = null): void
    {
        if ($paciente?->exists) {
            $this->authorize('update', $paciente);
            $this->form->cargar($paciente);
            $this->paso = 'datos';

            return;
        }

        $this->authorize('create', Paciente::class);
        $this->form->tipo_documento_id = TipoDocumento::paraPacientes()->where('codigo', 'CC')->value('id');
    }

    /**
     * Paso 1: busca el documento. Si ya existe, abre la ficha del paciente.
     */
    public function buscarDocumento(): void
    {
        $this->authorize('create', Paciente::class);

        $limpios = DatosPaciente::normalizar($this->form->datos());

        $this->validate(
            [
                'form.tipo_documento_id' => ['required', 'integer'],
                'form.numero_documento' => ['required', 'string', 'max:20'],
            ],
            attributes: [
                'form.tipo_documento_id' => 'tipo de documento',
                'form.numero_documento' => 'número de documento',
            ],
        );

        $existente = Paciente::query()
            ->where('tipo_documento_id', $limpios['tipo_documento_id'])
            ->where('numero_documento', $limpios['numero_documento'])
            ->first();

        if ($existente) {
            session()->flash('estado', "{$existente->nombre_completo} ya estaba registrado. Esta es su ficha.");
            $this->redirectRoute('pacientes.editar', $existente, navigate: true);

            return;
        }

        // Mismo número con otro tipo: suele ser la misma persona (TI que pasó a CC) o un tipo mal elegido.
        $this->mismoNumeroId = Paciente::query()
            ->where('numero_documento', $limpios['numero_documento'])
            ->where('tipo_documento_id', '!=', $limpios['tipo_documento_id'])
            ->value('id');

        $this->form->numero_documento = (string) $limpios['numero_documento'];
        $this->paso = 'datos';
    }

    public function cambiarDocumento(): void
    {
        if ($this->form->paciente === null) {
            $this->mismoNumeroId = null;
            $this->paso = 'documento';
        }
    }

    public function updatedFormEsIndependiente(bool $independiente): void
    {
        if ($independiente) {
            $this->form->empresa_id = null;
        }
    }

    public function updatedFormTieneDiscapacidad(bool $tiene): void
    {
        if (! $tiene) {
            $this->certificado = null;
            $this->resetValidation('certificado');
        }
    }

    public function quitarFotoNueva(): void
    {
        $this->foto = null;
    }

    public function guardar(): void
    {
        $this->form->paciente
            ? $this->authorize('update', $this->form->paciente)
            : $this->authorize('create', Paciente::class);

        $nuevo = $this->form->paciente === null;
        $estabaCompleto = $this->form->paciente?->registro_completo === true;

        $paciente = $this->form->guardar($this->foto, $this->certificado);

        session()->flash('estado', $nuevo ? "Paciente {$paciente->nombre_completo} registrado." : 'Cambios guardados.');

        // Al quedar completo el registro, el paciente firma una sola vez (decisión del 16 de diciembre de 2026).
        $firmar = ! $estabaCompleto && $paciente->puedeFirmar() && auth()->user()?->can('create', Consentimiento::class) === true
            && $paciente->firmaVigente()->isEmpty();

        $this->redirectRoute($firmar ? 'pacientes.firma' : 'pacientes.editar', $paciente, navigate: true);
    }

    #[Computed]
    public function edad(): ?int
    {
        try {
            $fecha = CarbonImmutable::createFromFormat('!Y-m-d', $this->form->fecha_nacimiento);
        } catch (Throwable) {
            return null;
        }

        if ($fecha === null || $fecha->format('Y-m-d') !== $this->form->fecha_nacimiento || $fecha->isFuture()) {
            return null;
        }

        return Edad::enAnios($fecha, CarbonImmutable::today());
    }

    /**
     * Con un documento que no es colombiano se pregunta la nacionalidad (plan §4.2).
     */
    public function pideNacionalidad(): bool
    {
        $tipo = $this->form->tipo_documento_id ? TipoDocumento::find($this->form->tipo_documento_id) : null;

        return $tipo !== null && ! $tipo->esColombiano();
    }

    /**
     * Opciones activas del catálogo más la que el paciente ya tenía, aunque hoy esté inactiva (plan §4.3).
     *
     * @param  class-string<Catalogo>  $modelo
     * @return Collection<int, Catalogo>
     */
    private function opciones(string $modelo, string $campo, bool $porOrden = false): Collection
    {
        $actual = $this->form->paciente?->getAttribute($campo);

        return $modelo::query()
            ->where(fn ($q) => $q->where('activo', true)->when($actual, fn ($q) => $q->orWhere('id', $actual)))
            ->when($porOrden, fn ($q) => $q->orderBy('orden'))
            ->when(is_subclass_of($modelo, CatalogoOficial::class) && $modelo::opcionesDelSistema() !== [], fn ($q) => $q->orderBy('es_del_sistema'))
            ->orderBy('nombre')
            ->get();
    }

    public function updatedSeccion(): void
    {
        $this->seccion = in_array($this->seccion, ['datos', 'ordenes'], true) ? $this->seccion : 'datos';
    }

    #[Computed]
    public function mismoNumero(): ?Paciente
    {
        return $this->mismoNumeroId ? Paciente::with('tipoDocumento')->find($this->mismoNumeroId) : null;
    }

    public function render(): View
    {
        $editando = $this->form->paciente !== null;
        $this->updatedSeccion();

        return view('livewire.registro.pacientes.formulario-paciente', [
            'editando' => $editando,
            'firmadoEn' => $editando ? $this->form->paciente?->firmaVigente()->first()?->firmado_en : null,
            'tiposDocumento' => TipoDocumento::paraPacientes()
                ->when($this->form->paciente, fn ($q) => $q->orWhere('id', $this->form->paciente?->tipo_documento_id))
                ->orderBy('nombre')
                ->get(),
            'sexos' => $this->opciones(Sexo::class, 'sexo_id'),
            'paises' => $this->opciones(Pais::class, 'nacionalidad_id'),
            'eps' => $this->opciones(Eps::class, 'eps_id'),
            'arl' => $this->opciones(Arl::class, 'arl_id'),
            'afp' => $this->opciones(Afp::class, 'afp_id'),
            'identidadesGenero' => $this->opciones(IdentidadGenero::class, 'identidad_genero_id', porOrden: true),
            'gruposEtnicos' => $this->opciones(GrupoEtnico::class, 'grupo_etnico_id'),
            'estadosCiviles' => $this->opciones(EstadoCivil::class, 'estado_civil_id', porOrden: true),
            'nivelesEducativos' => $this->opciones(NivelEducativo::class, 'nivel_educativo_id', porOrden: true),
            'zonas' => Zona::cases(),
        ])->title($editando ? 'Paciente' : 'Registrar paciente');
    }
}
