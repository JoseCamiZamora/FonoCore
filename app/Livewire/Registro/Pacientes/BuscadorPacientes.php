<?php

namespace App\Livewire\Registro\Pacientes;

use App\Models\Examen;
use App\Models\Paciente;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Buscador de pacientes de la barra superior (decisión del 21 dic 2026): por nombre, sin importar tildes, o por
 * documento, con o sin puntos. Lleva a la ficha del paciente, que es su perfil. Solo para quien ve pacientes.
 *
 * @property-read Collection<int, Paciente> $resultados
 */
class BuscadorPacientes extends Component
{
    public string $texto = '';

    /** Muestra resultados desde 3 letras o 5 dígitos (config/registro.php). */
    public function suficiente(): bool
    {
        $texto = trim($this->texto);
        $digitos = preg_replace('/[.\s,]/', '', $texto) ?? '';

        return ctype_digit($digitos)
            ? strlen($digitos) >= (int) config('registro.buscador.minimo_digitos')
            : mb_strlen($texto) >= (int) config('registro.buscador.minimo_letras');
    }

    /** @return Collection<int, Paciente> */
    #[Computed]
    public function resultados(): Collection
    {
        if (auth()->user()?->can('viewAny', Paciente::class) !== true || ! $this->suficiente()) {
            return new Collection;
        }

        return Paciente::query()
            ->buscar($this->texto)
            ->with(['tipoDocumento', 'empresa'])
            ->addSelect(['ultima_atencion' => Examen::query()
                ->join('ordenes', 'ordenes.id', '=', 'examenes.orden_id')
                ->whereColumn('ordenes.paciente_id', 'pacientes.id')
                ->selectRaw('max(examenes.iniciado_en)'),
            ])
            ->orderBy('primer_apellido')
            ->orderBy('primer_nombre')
            ->limit((int) config('registro.buscador.maximo_resultados'))
            ->get();
    }

    /** Enter en el buscador: abre el primero de la lista. */
    public function abrirPrimero(): void
    {
        $this->authorize('viewAny', Paciente::class);

        $primero = $this->resultados->first();

        if ($primero !== null) {
            $this->redirectRoute('pacientes.editar', $primero, navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.registro.pacientes.buscador-pacientes');
    }
}
