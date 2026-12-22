{{--
    Un bloque de la plantilla, para diligenciar: primero su componente propio, si tiene (HC-F3-03), y luego sus
    campos. Si tiene campos con sugerencia, ofrece aceptarlas todas.
--}}
@php($hallazgos = array_filter($bloque['campos'], fn ($c) => $c->esHallazgo()))
@php($hallazgosVacios = array_filter($hallazgos, fn ($c) => in_array($respuestas[$c->clave] ?? null, [null, ''], true)))
@php($recienMarcados = $this->normalesMarcados !== null && $this->normalesMarcados['bloque'] === "{$seccion}.{$indice}" ? $this->normalesMarcados['claves'] : [])
@php($negativosPorConfirmar = count(array_filter($bloque['campos'], fn ($c) => $c->esAntecedente() && in_array($c->clave, $porConfirmarVigentes, true) && ($respuestas[$c->clave] ?? null) === 'negativo')))
@php($conSugerencia = array_values(array_filter($bloque['campos'], fn ($c) => $c->sugerencia !== null)))
<section class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
    @if ($bloque['titulo'] || $conSugerencia !== [] || $negativosPorConfirmar > 0)
        <div class="flex flex-wrap items-center justify-between gap-3">
            @if ($bloque['titulo'])
                <flux:heading size="lg" level="2">{{ $bloque['titulo'] }}</flux:heading>
            @endif
            @if ($conSugerencia !== [])
                <flux:button size="sm" x-on:click="llamar('aceptarSugerencias', '{{ $seccion }}', {{ $indice }})">Aceptar las sugerencias</flux:button>
            @endif
            @if ($negativosPorConfirmar > 0)
                <flux:button x-on:click="llamar('confirmarNegativos', '{{ $seccion }}', {{ $indice }})" x-bind:disabled="guardando">{{ $negativosPorConfirmar === 1 ? 'Confirmar el negativo' : "Confirmar los {$negativosPorConfirmar} negativos" }}</flux:button>
            @endif
        </div>
    @endif

    @if ($conSugerencia !== [])
        <flux:text class="text-sm">El sistema sugiere a partir {{ $conSugerencia[0]->sugerencia->necesita() === \App\Domain\Plantillas\Widget::Vhi10 ? 'del VHI-10' : 'de los umbrales' }}. Usted confirma o elige otra opción.</flux:text>
    @endif

    @if ($hallazgosVacios !== [] || $recienMarcados !== [])
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-accent/40 bg-accent/5 px-5 py-3">
            @if ($recienMarcados !== [])
                <p role="status" class="min-w-64 flex-1 text-sm">Marcados como Normal: {{ collect($hallazgos)->filter(fn ($c) => in_array($c->clave, $recienMarcados, true))->map(fn ($c) => $c->etiqueta)->join(', ') }}.</p>
                <flux:button x-on:click="llamar('deshacerNormales')" x-bind:disabled="guardando">Deshacer</flux:button>
            @else
                <flux:text class="min-w-64 flex-1 text-sm">Marque primero lo que no esté normal. El botón pone Normal solo en los que siguen sin responder.</flux:text>
                <flux:button icon="check" x-on:click="llamar('marcarNormales', '{{ $seccion }}', {{ $indice }})" x-bind:disabled="guardando">Marcar los demás como Normal</flux:button>
            @endif
        </div>
    @endif

    @if ($bloque['widget'])
        @include('livewire.examen.widgets.'.$bloque['widget']->value, ['editable' => true])
    @endif

    @if ($bloque['campos'] !== [])
        <div class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
            @foreach ($bloque['campos'] as $campo)
                @include('livewire.examen.campo', ['campo' => $campo])
            @endforeach
        </div>
    @endif

    @php($distintas = array_filter($conSugerencia, fn ($c) => ($respuestas[$c->clave] ?? null) !== null && ($sugerencias[$c->sugerencia->value]['valor'] ?? null) !== null && $respuestas[$c->clave] !== $sugerencias[$c->sugerencia->value]['valor']))
    @if ($distintas !== [])
        <flux:callout variant="warning" icon="information-circle" heading="Eligió una opción distinta de la sugerida. La historia guardará las dos." />
    @endif
</section>
