{{--
    Un bloque de la plantilla, para diligenciar: primero su componente propio, si tiene (HC-F3-03), y luego sus
    campos. Si tiene campos con sugerencia, ofrece aceptarlas todas.
--}}
@php($conSugerencia = array_values(array_filter($bloque['campos'], fn ($c) => $c->sugerencia !== null)))
<section class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
    @if ($bloque['titulo'] || $conSugerencia !== [])
        <div class="flex flex-wrap items-center justify-between gap-3">
            @if ($bloque['titulo'])
                <flux:heading size="lg" level="2">{{ $bloque['titulo'] }}</flux:heading>
            @endif
            @if ($conSugerencia !== [])
                <flux:button size="sm" x-on:click="llamar('aceptarSugerencias', '{{ $seccion }}', {{ $indice }})">Aceptar las sugerencias</flux:button>
            @endif
        </div>
    @endif

    @if ($conSugerencia !== [])
        <flux:text class="text-sm">El sistema sugiere a partir {{ $conSugerencia[0]->sugerencia->necesita() === \App\Domain\Plantillas\Widget::Vhi10 ? 'del VHI-10' : 'de los umbrales' }}. Usted confirma o elige otra opción.</flux:text>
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
