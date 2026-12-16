<?php

namespace App\Livewire\Registro\Consentimientos;

use App\Enums\TipoTextoLegal;
use App\Models\TextoLegal;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Lo común de las pantallas donde se firma (la del paciente y la de una orden): los textos vigentes que se muestran y
 * su aceptación. Una sola casilla acepta los dos, pero cada uno se envía y se guarda aparte, con su versión.
 */
trait FirmaTextos
{
    /**
     * Versión de cada texto que se mostró al abrir la pantalla: tipo => id. Es la que se acepta; si mientras
     * tanto se publica otra, la Acción no registra.
     *
     * @var array<string, int>
     */
    #[Locked]
    public array $textosMostrados = [];

    /** @var array<string, bool> tipo => aceptado */
    public array $aceptados = [];

    protected function mostrarTextosVigentes(): void
    {
        foreach (TipoTextoLegal::cases() as $tipo) {
            $vigente = TextoLegal::vigente($tipo);
            if ($vigente !== null) {
                $this->textosMostrados[$tipo->value] = $vigente->id;
            }
            $this->aceptados[$tipo->value] = false;
        }
    }

    /** @return array<string, int> */
    protected function textosAceptados(): array
    {
        return array_filter(
            $this->textosMostrados,
            fn (int $id, string $tipo) => (bool) ($this->aceptados[$tipo] ?? false),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @return Collection<int, TextoLegal>
     */
    #[Computed]
    public function textos(): Collection
    {
        return TextoLegal::query()->whereIn('id', array_values($this->textosMostrados))->get()
            ->sortBy(fn (TextoLegal $texto) => array_search($texto->tipo, TipoTextoLegal::cases(), true))
            ->values();
    }

    /** @return array{hayBorrador: bool, borradorPermitido: bool, faltanTextos: bool} */
    protected function datosDeTextos(): array
    {
        return [
            'hayBorrador' => $this->textos()->contains(fn (TextoLegal $texto) => $texto->es_borrador),
            'borradorPermitido' => (bool) config('consentimientos.permitir_borrador'),
            'faltanTextos' => count($this->textosMostrados) < count(TipoTextoLegal::cases()),
        ];
    }
}
