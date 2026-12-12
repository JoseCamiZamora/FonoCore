<?php

namespace App\Livewire\Registro\Pacientes;

use App\Actions\Pacientes\ImportarPacientes as AccionImportar;
use App\Models\ImportacionPacientes;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Importar pacientes desde Excel (HC-F1-07; maqueta aprobada el 12 de diciembre de 2026).
 *
 * Se elige una empresa activa (todos los pacientes del archivo quedan con ella) y se sube el .xlsx. La
 * importación corre en cola; la pantalla consulta su avance cada pocos segundos y al final muestra el resumen
 * y las filas rechazadas. Al volver a la pantalla se ve la última importación del usuario.
 */
class ImportarPacientes extends Component
{
    use WithFileUploads;

    public ?int $empresaId = null;

    public ?TemporaryUploadedFile $archivo = null;

    #[Locked]
    public ?int $importacionId = null;

    public function mount(): void
    {
        $this->authorize('create', ImportacionPacientes::class);

        $this->importacionId = ImportacionPacientes::query()
            ->where('usuario_id', auth()->id())
            ->latest('id')
            ->value('id');
    }

    public function importar(): void
    {
        $this->authorize('create', ImportacionPacientes::class);
        $this->resetErrorBag();

        $usuario = auth()->user();
        abort_if($usuario === null, 403);

        try {
            $importacion = app(AccionImportar::class)($this->archivo, $this->empresaId, $usuario);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $mensajes, string $campo) => [
                    ($campo === 'empresa_id' ? 'empresaId' : $campo) => $mensajes,
                ])->all()
            );
        }

        $this->importacionId = $importacion->id;
        $this->archivo = null;
        unset($this->importacion);
    }

    #[Computed]
    public function importacion(): ?ImportacionPacientes
    {
        $importacion = $this->importacionId ? ImportacionPacientes::with('empresa')->find($this->importacionId) : null;

        if ($importacion !== null) {
            $this->authorize('view', $importacion);
        }

        return $importacion;
    }

    public function render(): View
    {
        return view('livewire.registro.pacientes.importar-pacientes')->title('Importar pacientes');
    }
}
