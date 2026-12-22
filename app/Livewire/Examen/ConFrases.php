<?php

namespace App\Livewire\Examen;

use App\Actions\Frases\EliminarFrase;
use App\Actions\Frases\GuardarFrase;
use App\Domain\Plantillas\ReglasValidacion;
use App\Domain\Plantillas\TipoCampo;
use App\Domain\Plantillas\Widget;
use App\Models\FraseGuardada;
use App\Support\Examenes\RemisionesHistoria;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * «Mis frases» de la historia abierta (HC-F5-08): los textos que la profesional repite, en los campos de texto largo y
 * en el motivo de cada remisión. Un destino es la clave del campo, o "remision:{id}" para un motivo.
 *
 * @property-read Collection<int, FraseGuardada> $frases
 */
trait ConFrases
{
    /** Donde está abierto el panel, o null. Solo hay uno a la vez. */
    #[Locked]
    public ?string $frasesEn = null;

    #[Locked]
    public string $avisoFrases = '';

    /** @return Collection<int, FraseGuardada> */
    #[Computed]
    public function frases(): Collection
    {
        $campo = $this->frasesEn === null ? null : $this->campoDeFrases($this->frasesEn);

        return FraseGuardada::query()
            ->where('profesional_id', auth()->user()->profesional->id ?? 0)
            ->where('campo', $campo ?? '')
            ->latest('id')
            ->get();
    }

    public function alternarFrases(string $destino): bool
    {
        $this->authorize('viewAny', FraseGuardada::class);
        $this->frasesEn = $this->frasesEn === $destino || $this->campoDeFrases($destino) === null ? null : $destino;
        $this->avisoFrases = '';
        unset($this->frases);

        return true;
    }

    /** Agrega la frase a lo que ya hay escrito, y guarda la historia. */
    public function insertarFrase(int $frase): bool
    {
        $elegida = $this->frases->firstWhere('id', $frase);

        if ($this->frasesEn === null || $elegida === null) {
            return true;
        }

        $esMotivo = str_starts_with($this->frasesEn, 'remision:');
        $actual = $this->textoDe($this->frasesEn);
        // El motivo de una remisión es de un solo renglón.
        $nuevo = $actual === '' ? $elegida->texto : $actual.($esMotivo ? ' ' : "\n").$elegida->texto;
        $maximo = $esMotivo ? RemisionesHistoria::MAX_MOTIVO : ($this->plantilla->campos[$this->frasesEn]->max ?? ReglasValidacion::MAX_TEXTO_LARGO);

        if (mb_strlen($nuevo) > $maximo) {
            $this->avisoFrases = "No cabe: este campo admite hasta {$maximo} caracteres.";

            return true;
        }

        if ($esMotivo) {
            $this->remisiones[(int) substr($this->frasesEn, 9)]['motivo'] = $nuevo;
        } else {
            $this->respuestas[$this->frasesEn] = $nuevo;
            $this->confirmarLoCambiado();
        }

        $this->avisoFrases = 'Frase insertada. La puede cambiar en el campo.';

        return $this->guardar();
    }

    /** Guarda como frase lo que hay escrito en el campo. */
    public function guardarFrase(): bool
    {
        $this->authorize('create', FraseGuardada::class);
        $campo = $this->frasesEn === null ? null : $this->campoDeFrases($this->frasesEn);

        if ($this->frasesEn === null || $campo === null) {
            return true;
        }

        try {
            app(GuardarFrase::class)(auth()->user()->profesional ?? abort(403), $campo, $this->textoDe($this->frasesEn));
            $this->avisoFrases = 'Frase guardada.';
        } catch (ValidationException $e) {
            $this->avisoFrases = $e->validator->errors()->first();
        }

        unset($this->frases);

        return true;
    }

    public function eliminarFrase(int $frase): bool
    {
        $elegida = FraseGuardada::find($frase);

        if ($elegida !== null) {
            $this->authorize('delete', $elegida);
            app(EliminarFrase::class)($elegida);
            $this->avisoFrases = 'Frase eliminada. Las historias que ya la usaron no cambian.';
        }

        unset($this->frases);

        return true;
    }

    /** Con qué nombre se guardan las frases de un destino, o null si ahí no se usan. */
    private function campoDeFrases(string $destino): ?string
    {
        if (preg_match('/\Aremision:(\d+)\z/', $destino, $partes) === 1) {
            return $this->plantilla->tiene(Widget::Remisiones) && isset($this->remisiones[(int) $partes[1]]) ? FraseGuardada::MOTIVO_REMISION : null;
        }

        return ($this->plantilla->campos[$destino] ?? null)?->tipo === TipoCampo::TextoLargo ? $destino : null;
    }

    private function textoDe(string $destino): string
    {
        $texto = str_starts_with($destino, 'remision:')
            ? ($this->remisiones[(int) substr($destino, 9)]['motivo'] ?? '')
            : ($this->respuestas[$destino] ?? '');

        return is_string($texto) ? trim($texto) : '';
    }
}
