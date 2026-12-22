{{-- Cuestionario VHI-10 (HC-F4-01). Cada respuesta recalcula el puntaje. Las preguntas vienen de la versión de la plantilla. --}}
@php($escala = \App\Domain\Voz\CalculadoraVhi10::ESCALA)
@if ($editable)
    <flux:text class="text-sm">Lea cada frase al trabajador y marque con qué frecuencia le pasa: {{ collect($escala)->map(fn ($texto, $puntaje) => $puntaje.' '.mb_strtolower($texto))->join(' · ') }}.</flux:text>
    <div class="flex flex-col">
        @foreach ($bloque['preguntas'] as $item => $pregunta)
            <fieldset wire:key="vhi10-{{ $item }}" data-dato="vhi10.{{ $item }}" class="border-t border-zinc-200 py-2.5 dark:border-zinc-700">
                <legend class="sr-only">{{ $item }}. {{ $pregunta['texto'] }}</legend>
                <div class="flex flex-wrap items-center justify-between gap-x-5 gap-y-2">
                    <span aria-hidden="true" class="flex min-w-0 flex-1 basis-72 gap-2.5 text-sm">
                        <strong class="w-5 shrink-0 tabular-nums">{{ $item }}</strong>
                        <span>{{ $pregunta['texto'] }}<span class="block text-xs text-zinc-600 dark:text-zinc-300">{{ $pregunta['dominio']->etiqueta() }}</span></span>
                    </span>
                    <span class="flex gap-1.5">
                        @foreach ($escala as $puntaje => $texto)
                            <label title="{{ $texto }}" class="relative flex size-11 cursor-pointer items-center justify-center rounded-lg border border-zinc-300 text-sm font-semibold tabular-nums text-zinc-600 has-[:checked]:border-accent has-[:checked]:bg-accent has-[:checked]:text-accent-foreground has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent has-[:focus-visible]:ring-offset-2 dark:border-zinc-600 dark:text-zinc-300">
                                <input type="radio" wire:model.live="vhi10.{{ $item }}" name="vhi10_{{ $item }}" value="{{ $puntaje }}" aria-label="{{ $puntaje }}, {{ $texto }}" class="sr-only" />
                                <span aria-hidden="true">{{ $puntaje }}</span>
                            </label>
                        @endforeach
                    </span>
                </div>
                <flux:error name="vhi10.{{ $item }}" />
            </fieldset>
        @endforeach
    </div>
@else
    @php($puntajes = \App\Support\Examenes\Vhi10Historia::deExamen($examen ?? $this->examen))
    <ol class="text-sm">
        @foreach ($bloque['preguntas'] as $item => $pregunta)
            <li wire:key="vhi10-lectura-{{ $item }}" class="flex flex-wrap justify-between gap-x-4 border-t border-zinc-100 py-2 dark:border-zinc-800">
                <span class="text-zinc-600 dark:text-zinc-300">{{ $item }}. {{ $pregunta['texto'] }}</span>
                <span class="font-medium">{{ isset($puntajes[$item]) ? $puntajes[$item].' · '.$escala[$puntajes[$item]] : '—' }}</span>
            </li>
        @endforeach
    </ol>
@endif
