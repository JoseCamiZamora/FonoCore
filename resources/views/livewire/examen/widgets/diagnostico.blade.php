{{--
    Diagnósticos (HC-F3-04): CIE-11 y, durante la transición, CIE-10 (codificación dual), tipo, origen y observaciones.
    Al elegir la CIE-10 se propone la CIE-11 si hay una equivalencia propia; la profesional la puede cambiar.
--}}
@if ($editable)
    @php($maximo = (int) config('clinico.diagnosticos_maximo'))
    <div class="flex flex-col gap-4">
        @foreach ($diagnosticos as $i => $fila)
            <fieldset wire:key="diagnostico-{{ $i }}" data-dato="diagnosticos.{{ $i }}" class="flex flex-col gap-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <legend class="font-semibold">{{ $i === 0 ? 'Diagnóstico principal' : 'Diagnóstico '.($i + 1) }}</legend>
                    @if ($i > 0)
                        <flux:button size="sm" variant="ghost" x-on:click="llamar('quitarDiagnostico', {{ $i }})">Quitar</flux:button>
                    @endif
                </div>
                <flux:error name="diagnosticos.{{ $i }}" />

                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($pideCie10 ? ['cie10', 'cie11'] : ['cie11'] as $catalogo)
                        @php($nombreCatalogo = $catalogo === 'cie11' ? 'CIE-11' : 'CIE-10')
                        @php($elegido = $cie['elegidos'][$catalogo][(int) $fila["{$catalogo}_id"]] ?? null)
                        @php($resultados = $cie['resultados'][$i][$catalogo] ?? null)
                        <div wire:key="diagnostico-{{ $i }}-{{ $catalogo }}" data-dato="diagnosticos.{{ $i }}.{{ $catalogo }}_id" class="flex min-w-0 flex-col gap-2">
                            <span class="text-sm font-medium">{{ $nombreCatalogo }} *</span>
                            @if ($elegido)
                                <div class="flex items-start justify-between gap-3 rounded-lg border border-accent bg-accent/10 px-3 py-2">
                                    <span class="min-w-0 text-sm"><strong class="tabular-nums">{{ $elegido->codigo }}</strong> · {{ $elegido->nombre }}</span>
                                    <flux:button size="sm" variant="ghost" x-on:click="llamar('quitarCie', {{ $i }}, '{{ $catalogo }}')" aria-label="Cambiar el código {{ $nombreCatalogo }}">Cambiar</flux:button>
                                </div>
                                @if ($catalogo === 'cie11' && ($cie11Propuesta[$i] ?? false))
                                    <flux:text class="text-sm">Propuesta por la equivalencia de la CIE-10. Puede cambiarla.</flux:text>
                                @endif
                            @else
                                <flux:input
                                    wire:model.live.debounce.300ms="busquedaCie.{{ $i }}.{{ $catalogo }}"
                                    icon="magnifying-glass"
                                    :aria-label="'Buscar '.$nombreCatalogo.' por código o por palabra'"
                                    placeholder="Código o palabra, por ejemplo «ruido»"
                                    autocomplete="off"
                                />
                                @if ($resultados !== null)
                                    @if ($resultados->isEmpty())
                                        <flux:text class="text-sm">Sin resultados. Escriba al menos {{ \App\Support\Examenes\BuscadorCie::MINIMO }} letras o pruebe con otra palabra.</flux:text>
                                    @else
                                        <ul role="list" class="flex max-h-72 flex-col overflow-y-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                                            @foreach ($resultados as $codigo)
                                                <li wire:key="resultado-{{ $i }}-{{ $catalogo }}-{{ $codigo->id }}" class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                                                    <button type="button" x-on:click="llamar('elegirCie', {{ $i }}, '{{ $catalogo }}', {{ $codigo->id }})" class="flex min-h-11 w-full gap-3 px-3 py-2 text-start text-sm hover:bg-zinc-100 focus-visible:bg-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:bg-zinc-800">
                                                        <strong class="w-16 shrink-0 tabular-nums">{{ $codigo->codigo }}</strong>
                                                        <span class="min-w-0">{{ $codigo->nombre }}</span>
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @elseif ($catalogo === 'cie10')
                                    <flux:text class="text-sm">Si esa CIE-10 ya tiene equivalencia, la CIE-11 se llena sola.</flux:text>
                                @endif
                            @endif
                            <flux:error name="diagnosticos.{{ $i }}.{{ $catalogo }}_id" />
                        </div>
                    @endforeach
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <flux:select wire:model="diagnosticos.{{ $i }}.tipo" label="Tipo">
                        <flux:select.option value="">Elija una opción</flux:select.option>
                        @foreach (\App\Enums\TipoDiagnostico::cases() as $tipo)
                            <flux:select.option :value="$tipo->value">{{ $tipo->etiqueta() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="diagnosticos.{{ $i }}.origen" label="Origen">
                        <flux:select.option value="">Elija una opción</flux:select.option>
                        @foreach (\App\Enums\OrigenDiagnostico::cases() as $origen)
                            <flux:select.option :value="$origen->value">{{ $origen->etiqueta() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:textarea wire:model="diagnosticos.{{ $i }}.observaciones" label="Observaciones" rows="2" :maxlength="\App\Support\Examenes\DiagnosticosHistoria::MAX_OBSERVACIONES" />
            </fieldset>
        @endforeach

        @if (count($diagnosticos) < $maximo)
            <div><flux:button size="sm" icon="plus" x-on:click="llamar('agregarDiagnostico')">Agregar otro diagnóstico</flux:button></div>
        @endif
    </div>
@else
    @php($lista = ($examen ?? $this->examen)->diagnosticos()->with(['cie11', 'cie10'])->get())
    @forelse ($lista as $diagnostico)
        <dl wire:key="diagnostico-lectura-{{ $diagnostico->id }}" class="grid gap-x-8 border-t border-zinc-100 py-2 text-sm sm:grid-cols-2 dark:border-zinc-800">
            <div class="sm:col-span-2 font-semibold">{{ $diagnostico->posicion === 1 ? 'Diagnóstico principal' : 'Diagnóstico '.$diagnostico->posicion }}</div>
            @foreach (['CIE-11' => $diagnostico->cie11, 'CIE-10' => $diagnostico->cie10] as $etiqueta => $codigo)
                @if ($codigo || $etiqueta === 'CIE-11')
                    <div class="flex flex-wrap justify-between gap-x-4 py-1">
                        <dt class="text-zinc-600 dark:text-zinc-300">{{ $etiqueta }}</dt>
                        <dd class="font-medium">{{ $codigo ? "{$codigo->codigo} · {$codigo->nombre}" : '—' }}</dd>
                    </div>
                @endif
            @endforeach
            <div class="flex flex-wrap justify-between gap-x-4 py-1">
                <dt class="text-zinc-600 dark:text-zinc-300">Tipo</dt>
                <dd class="font-medium">{{ $diagnostico->tipo?->etiqueta() ?? '—' }}</dd>
            </div>
            <div class="flex flex-wrap justify-between gap-x-4 py-1">
                <dt class="text-zinc-600 dark:text-zinc-300">Origen</dt>
                <dd class="font-medium">{{ $diagnostico->origen?->etiqueta() ?? '—' }}</dd>
            </div>
            @if ($diagnostico->observaciones)
                <div class="flex flex-col gap-1 py-1 sm:col-span-2">
                    <dt class="text-zinc-600 dark:text-zinc-300">Observaciones</dt>
                    <dd class="whitespace-pre-line break-words font-medium">{{ $diagnostico->observaciones }}</dd>
                </div>
            @endif
        </dl>
    @empty
        <flux:text class="text-sm">Sin diagnósticos.</flux:text>
    @endforelse
@endif
