<?php

namespace App\Livewire\Admin\Profesionales;

use App\Actions\Admin\Profesionales\CambiarEstadoProfesional;
use App\Actions\Admin\Profesionales\GuardarProfesional;
use App\Enums\Permiso;
use App\Models\Profesional;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Profesionales (HC-F1-03): a la izquierda quienes diligencian la HC (por permiso, no por rol);
 * a la derecha su registro, especialidad y firma.
 */
#[Title('Profesionales')]
class GestionProfesionales extends Component
{
    use WithFileUploads;

    #[Url(as: 'usuario')]
    public ?int $usuarioId = null;

    public string $registro_profesional = '';

    public string $especialidad = '';

    public ?TemporaryUploadedFile $firma = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Profesional::class);

        if ($this->usuarioId !== null) {
            $this->elegir($this->usuarioId);
        }
    }

    public function elegir(int $usuarioId): void
    {
        $usuario = $this->candidatas()->firstWhere('id', $usuarioId);
        abort_if($usuario === null, 404);

        $this->usuarioId = $usuario->id;
        $this->registro_profesional = $usuario->profesional->registro_profesional ?? '';
        $this->especialidad = $usuario->profesional->especialidad ?? (string) config('profesionales.especialidad_por_defecto', 'Fonoaudiología');
        $this->firma = null;
        $this->resetErrorBag();
    }

    public function guardar(): void
    {
        $usuario = $this->seleccionada();
        abort_if($usuario === null, 404);

        $usuario->profesional
            ? $this->authorize('update', $usuario->profesional)
            : $this->authorize('create', Profesional::class);

        $this->resetErrorBag();

        try {
            app(GuardarProfesional::class)($usuario, $this->only(['registro_profesional', 'especialidad']), $this->firma);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $this->addError($campo, $mensajes[0]);
            }

            return;
        }

        $this->firma = null;
        unset($this->candidatas);
        session()->flash('estado', "Datos profesionales de «{$usuario->name}» guardados.");
    }

    public function cambiarEstado(bool $activo): void
    {
        $profesional = $this->seleccionada()?->profesional;
        abort_if($profesional === null, 404);
        $this->authorize('cambiarEstado', $profesional);

        app(CambiarEstadoProfesional::class)($profesional, $activo);
        unset($this->candidatas);
    }

    /**
     * Usuarios activos que diligencian la HC, con sus datos profesionales si ya los tienen.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function candidatas(): Collection
    {
        return User::permission(Permiso::DiligenciarHistoriaClinica->value)
            ->activos()
            ->with('profesional')
            ->orderBy('name')
            ->get();
    }

    public function seleccionada(): ?User
    {
        return $this->usuarioId ? $this->candidatas()->firstWhere('id', $this->usuarioId) : null;
    }

    public function render(): View
    {
        return view('livewire.admin.profesionales.gestion-profesionales', [
            'seleccionada' => $this->seleccionada(),
        ]);
    }
}
