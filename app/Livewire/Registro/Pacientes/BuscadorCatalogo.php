<?php

namespace App\Livewire\Registro\Pacientes;

use App\Models\Catalogos\Cuoc;
use App\Models\Catalogos\CuocDenominacion;
use App\Models\Catalogos\Municipio;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Modelable;
use Livewire\Component;

/**
 * Buscador para catálogos demasiado grandes para una lista desplegable (HC-F1-04):
 *
 * - "municipios": ciudad del paciente (DIVIPOLA, ~1.100 municipios), con su departamento.
 * - "ocupaciones": se busca por denominación de la CUOC (14.366 nombres de cargos) y se guarda la
 *   ocupación de 5 dígitos a la que pertenece (CLAUDE.md §4).
 *
 * Uso: <livewire:registro.pacientes.buscador-catalogo catalogo="municipios" wire:model="form.municipio_id" etiqueta="Ciudad" />
 * Solo ofrece opciones activas; una ya elegida se muestra aunque hoy esté inactiva (plan §4.3).
 */
class BuscadorCatalogo extends Component
{
    #[Modelable]
    public ?int $valor = null;

    #[Locked]
    public string $catalogo = 'municipios';

    #[Locked]
    public string $etiqueta = '';

    /** Solo marca el campo con asterisco: lo exige quien guarda. */
    #[Locked]
    public bool $obligatorio = false;

    #[Locked]
    public string $marcador = '';

    public string $buscar = '';

    public function mount(): void
    {
        if (! in_array($this->catalogo, ['municipios', 'ocupaciones'], true)) {
            throw new InvalidArgumentException("Catálogo de búsqueda desconocido: {$this->catalogo}");
        }

        $this->authorize('viewAny', $this->catalogo === 'municipios' ? Municipio::class : Cuoc::class);
    }

    /**
     * @return Collection<int, array{id: int, texto: string, detalle: string}>
     */
    #[Computed]
    public function resultados(): Collection
    {
        if (mb_strlen(trim($this->buscar)) < 2) {
            return collect();
        }

        $limite = (int) config('registro.resultados_buscador');

        if ($this->catalogo === 'municipios') {
            return Municipio::activos()->buscar($this->buscar)->with('departamento')
                ->orderBy('nombre')->limit($limite)->get()
                ->map(fn (Municipio $m) => ['id' => $m->id, 'texto' => $m->nombre, 'detalle' => (string) $m->departamento?->nombre]);
        }

        return CuocDenominacion::activos()->buscar($this->buscar)
            ->whereHas('ocupacion', fn ($q) => $q->where('activo', true))
            ->with('ocupacion')
            ->orderBy('nombre')->limit($limite)->get()
            ->map(fn (CuocDenominacion $d) => [
                'id' => $d->cuoc_id,
                'texto' => $d->nombre,
                'detalle' => "Ocupación {$d->ocupacion?->codigo} · {$d->ocupacion?->nombre}",
            ]);
    }

    /**
     * @return array{texto: string, detalle: string, activo: bool}|null
     */
    #[Computed]
    public function seleccionada(): ?array
    {
        if ($this->valor === null) {
            return null;
        }

        if ($this->catalogo === 'municipios') {
            $municipio = Municipio::with('departamento')->find($this->valor);

            return $municipio ? ['texto' => $municipio->nombre, 'detalle' => (string) $municipio->departamento?->nombre, 'activo' => $municipio->activo] : null;
        }

        $ocupacion = Cuoc::find($this->valor);

        return $ocupacion ? ['texto' => $ocupacion->nombre, 'detalle' => "Ocupación {$ocupacion->codigo}", 'activo' => $ocupacion->activo] : null;
    }

    public function elegir(int $id): void
    {
        $existe = $this->catalogo === 'municipios'
            ? Municipio::activos()->whereKey($id)->exists()
            : Cuoc::activos()->whereKey($id)->exists();

        abort_unless($existe, 404);

        $this->valor = $id;
        $this->buscar = '';
        unset($this->seleccionada, $this->resultados);
    }

    public function quitar(): void
    {
        $this->valor = null;
        unset($this->seleccionada);
    }

    public function render(): View
    {
        return view('livewire.registro.pacientes.buscador-catalogo');
    }
}
