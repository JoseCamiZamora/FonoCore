<?php

namespace App\Livewire\Admin\Catalogos;

use App\Actions\Admin\Catalogos\CambiarEstadoCatalogo;
use App\Actions\Admin\Catalogos\GuardarCatalogoInterno;
use App\Enums\CatalogoAdministrable;
use App\Models\Catalogos\Catalogo;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Catálogos (HC-F1-03): internos con crear y editar; oficiales solo activar o desactivar.
 * Lo inactivo se ve marcando "Mostrar inactivos".
 */
#[Title('Catálogos')]
class GestionCatalogos extends Component
{
    use WithPagination;

    #[Url]
    public string $catalogo = 'estados-civiles';

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    #[Url(except: false)]
    public bool $inactivos = false;

    public bool $mostrarFormulario = false;

    #[Locked]
    public ?int $editandoId = null;

    public string $codigo = '';

    public string $nombre = '';

    public int|string $orden = 0;

    /** @var array<string, string> */
    public array $extras = [];

    public function mount(): void
    {
        $this->catalogo = $this->actual()->value;
        $this->authorize('viewAny', $this->actual()->modelo());
    }

    public function elegir(string $catalogo): void
    {
        $this->catalogo = (CatalogoAdministrable::tryFrom($catalogo) ?? CatalogoAdministrable::EstadosCiviles)->value;
        $this->buscar = '';
        $this->mostrarFormulario = false;
        $this->resetPage();
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function updatedInactivos(): void
    {
        $this->resetPage();
    }

    public function nueva(): void
    {
        $this->authorize('create', $this->actual()->modelo());
        abort_if($this->actual()->esOficial(), 403);

        $this->editandoId = null;
        $this->codigo = '';
        $this->nombre = '';
        $this->orden = 0;
        $modelo = $this->actual()->modelo();
        $this->extras = $this->extrasDe(new $modelo);
        $this->resetErrorBag();
        $this->mostrarFormulario = true;
    }

    public function editar(int $id): void
    {
        $opcion = $this->buscarOpcion($id);
        $this->authorize('update', $opcion);

        $this->editandoId = $opcion->id;
        $this->codigo = (string) $opcion->getAttribute('codigo');
        $this->nombre = (string) $opcion->getAttribute('nombre');
        $this->orden = (int) $opcion->getAttribute('orden');
        $this->extras = $this->extrasDe($opcion);
        $this->resetErrorBag();
        $this->mostrarFormulario = true;
    }

    public function guardar(): void
    {
        $opcion = $this->editandoId ? $this->buscarOpcion($this->editandoId) : null;
        $opcion ? $this->authorize('update', $opcion) : $this->authorize('create', $this->actual()->modelo());

        $this->resetErrorBag();

        try {
            app(GuardarCatalogoInterno::class)($this->actual(), $opcion, [
                'codigo' => $this->codigo,
                'nombre' => $this->nombre,
                'orden' => $this->orden,
            ] + $this->extras);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError(array_key_exists($campo, $this->extras) ? "extras.{$campo}" : $campo, $mensajes[0]);
            }

            return;
        }

        $this->mostrarFormulario = false;
        session()->flash('estado', 'Opción guardada.');
    }

    public function cambiarEstado(int $id, bool $activo): void
    {
        $opcion = $this->buscarOpcion($id);
        $this->authorize('cambiarEstado', $opcion);

        app(CambiarEstadoCatalogo::class)($opcion, $activo);
    }

    public function actual(): CatalogoAdministrable
    {
        return CatalogoAdministrable::tryFrom($this->catalogo) ?? CatalogoAdministrable::EstadosCiviles;
    }

    /**
     * @return LengthAwarePaginator<int, Catalogo>
     */
    #[Computed]
    public function opciones(): LengthAwarePaginator
    {
        $catalogo = $this->actual();
        $consulta = $catalogo->modelo()::query()
            ->when(! $this->inactivos, fn ($q) => $q->where('activo', true))
            ->buscar($this->buscar);

        $catalogo->esOficial()
            ? $consulta->orderBy('codigo')
            : $consulta->orderBy('orden')->orderBy('nombre');

        return $consulta->paginate((int) config('empresas.por_pagina'));
    }

    /**
     * Fuente y versión de un catálogo oficial, según su última importación.
     */
    #[Computed]
    public function fuente(): ?string
    {
        if (! $this->actual()->esOficial()) {
            return null;
        }

        $fila = $this->actual()->modelo()::query()
            ->whereNotNull('importado_en')
            ->orderByDesc('importado_en')
            ->first(['fuente', 'version_fuente']);

        return $fila ? $fila->getAttribute('fuente').' ('.$fila->getAttribute('version_fuente').')' : 'Sin importar todavía';
    }

    public function render(): View
    {
        return view('livewire.admin.catalogos.gestion-catalogos', [
            'actual' => $this->actual(),
            'internos' => CatalogoAdministrable::internos(),
            'oficiales' => CatalogoAdministrable::oficiales(),
        ]);
    }

    /**
     * Las columnas propias del catálogo como las usa el formulario; en una opción nueva, sus valores por defecto.
     *
     * @return array<string, string>
     */
    private function extrasDe(Catalogo $opcion): array
    {
        $extras = [];

        foreach (array_keys($this->actual()->camposExtra()) as $campo) {
            $valor = $opcion->getAttribute($campo);
            $extras[$campo] = is_bool($valor) ? (string) (int) $valor : (string) $valor;
        }

        return $extras;
    }

    private function buscarOpcion(int $id): Catalogo
    {
        return $this->actual()->modelo()::query()->findOrFail($id);
    }
}
