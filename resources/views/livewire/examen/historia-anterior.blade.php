{{-- Traer antecedentes de la última historia cerrada, y lo que falta confirmar de lo traído (HC-F5-08). --}}
@php($deEstaSeccion = array_intersect(array_map(fn ($c) => $c->clave, $this->plantilla->camposDe($seccion)), $porConfirmarVigentes))
@if ($deEstaSeccion !== [])
    @php($cuantas = count($deEstaSeccion))
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-6 py-4 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
        <div class="min-w-64 flex-1 text-sm">
            <h2 class="text-base font-semibold">{{ $cuantas === 1 ? 'Falta 1 respuesta por confirmar' : "Faltan {$cuantas} respuestas por confirmar" }}</h2>
            <p>{{ $cuantas === 1 ? 'Viene' : 'Vienen' }} de la historia del {{ $this->historiaTraida?->cerrado_en?->timezone(config('app.timezone'))->translatedFormat('j \d\e F \d\e Y') }}. Toque la respuesta para confirmarla, o elija la otra si cambió.</p>
            @include('livewire.examen.notas-de-la-anterior', ['anterior' => $this->historiaTraida])
        </div>
        <flux:button x-on:click="llamar('quitarLoTraido')" x-bind:disabled="guardando">Quitar lo que falta confirmar</flux:button>
    </div>
@elseif ($this->historiaAnterior !== null)
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-accent/40 bg-accent/5 px-6 py-4">
        <div class="min-w-64 flex-1">
            <flux:heading level="2">Tiene una historia de {{ $this->examen->tipoExamen->nombre }} del {{ $this->historiaAnterior->cerrado_en?->timezone(config('app.timezone'))->translatedFormat('j \d\e F \d\e Y') }}</flux:heading>
            <flux:text class="text-sm">Puede traer sus antecedentes y trabajos anteriores para no preguntarlos desde cero. Quedan por confirmar.</flux:text>
            @include('livewire.examen.notas-de-la-anterior', ['anterior' => $this->historiaAnterior])
        </div>
        <flux:button variant="primary" x-on:click="llamar('traerHistoriaAnterior')" x-bind:disabled="guardando">Traer de esa historia</flux:button>
    </div>
@endif
