<div
    x-data="historiaClinica({{ (int) config('clinico.guardado_automatico_segundos') }})"
    x-on:input="cambio()"
    x-on:change="cambio()"
    x-on:beforeunload.window="alSalirDeLaPagina($event)"
>
    @include('livewire.examen.encabezado', ['examen' => $this->examen, 'salir' => true, 'acciones' => 'livewire.examen.estado-guardado'])

    <div class="mx-auto grid max-w-7xl items-start gap-6 px-4 py-7 sm:px-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
        <nav aria-label="Secciones de la historia" class="flex flex-col gap-1 lg:sticky lg:top-6">
            @foreach ($titulos as $clave => $titulo)
                @php($faltan = count($pendientes[$clave] ?? []))
                <button
                    type="button"
                    wire:key="seccion-{{ $clave }}"
                    x-on:click="irA('{{ $clave }}')"
                    @if ($seccion === $clave) aria-current="step" @endif
                    @class([
                        'flex min-h-12 items-center gap-3 rounded-lg px-3 py-2 text-start text-sm',
                        'bg-accent/10 font-semibold text-accent-content' => $seccion === $clave,
                        'hover:bg-zinc-100 dark:hover:bg-zinc-700' => $seccion !== $clave,
                    ])
                >
                    <span class="w-4 tabular-nums">{{ $loop->iteration }}</span>
                    <span class="flex flex-col">
                        {{ $titulo }}
                        @if ($faltan > 0)
                            <span class="text-xs font-semibold text-amber-800 dark:text-amber-300">{{ $faltan === 1 ? 'Falta 1' : "Faltan {$faltan}" }}</span>
                        @elseif (isset($pendientes[$clave]))
                            <span class="text-xs font-normal text-green-800 dark:text-green-300">Completa</span>
                        @endif
                    </span>
                </button>
            @endforeach
            <div class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                <flux:modal.trigger name="cancelar-historia">
                    <flux:button variant="ghost" size="sm">Cancelar historia</flux:button>
                </flux:modal.trigger>
            </div>
        </nav>

        <main class="flex min-w-0 flex-col gap-5">
            <div>
                <flux:text class="text-sm">Sección {{ $numero }} de {{ count($titulos) }}</flux:text>
                <flux:heading size="xl" level="1" x-ref="titulo" tabindex="-1" class="outline-hidden">{{ $titulos[$seccion] }}</flux:heading>
            </div>

            @error('examen')
                <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
            @enderror
            @if (session('estado'))
                <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
            @endif
            @if ($this->examen->plantilla?->es_borrador)
                <flux:callout variant="warning" icon="exclamation-triangle" heading="Plantilla de prueba: todavía no tiene la aprobación de la profesional. No la use para atender." />
            @endif

            @include('livewire.examen.datos-heredados', ['examen' => $this->examen, 'editable' => true])

            @if ($seccion === \App\Livewire\Examen\FormularioExamen::REVISAR)
                @include('livewire.examen.revisar')
            @else
                <div wire:key="contenido-{{ $seccion }}" class="flex flex-col gap-5">
                    @php($camposDeSeccion = $this->plantilla->camposDe($seccion))
                    @if (array_uintersect($camposDeSeccion, $this->plantilla->camposQueSeTraen(), fn ($a, $b) => strcmp($a->clave, $b->clave)) !== [])
                        @include('livewire.examen.historia-anterior')
                    @endif
                    {{-- Con todo traído de la historia anterior no hay nada que marcar: solo confirmar. --}}
                    @if (collect($camposDeSeccion)->contains(fn ($campo) => $campo->esAntecedente() && ($porConfirmarVigentes === [] || in_array($respuestas[$campo->clave] ?? null, [null, ''], true))))
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-accent/40 bg-accent/5 px-6 py-4">
                            <flux:text class="min-w-64 flex-1">Marque primero los positivos. El botón pone Negativo solo en los que siguen sin responder.</flux:text>
                            <flux:button icon="check" x-on:click="llamar('marcarNegativos', '{{ $seccion }}')" x-bind:disabled="guardando">Marcar los demás como Negativo</flux:button>
                        </div>
                    @endif
                    @foreach ($this->plantilla->secciones[$seccion]['bloques'] as $indice => $bloque)
                        @include('livewire.examen.bloque')
                    @endforeach
                </div>
            @endif

            {{-- Siempre a la vista mientras haya una sección siguiente: es lo que más se usa. --}}
            <div
                @if ($siguiente) data-barra-historia @endif
                @class([
                    'flex flex-wrap justify-between gap-3',
                    'sticky bottom-0 z-10 rounded-t-xl border border-b-0 border-zinc-200 bg-white px-6 py-3 dark:border-zinc-700 dark:bg-zinc-900' => $siguiente,
                ])
            >
                <div>
                    @if ($anterior)
                        <flux:button x-on:click="irA('{{ $anterior }}')">Anterior</flux:button>
                    @endif
                </div>
                @if ($siguiente)
                    <flux:button variant="primary" x-on:click="irA('{{ $siguiente }}')">Siguiente: {{ $titulos[$siguiente] }}</flux:button>
                @endif
            </div>
        </main>
    </div>

    @include('livewire.examen.ventana-cancelar-historia')
    @include('livewire.examen.ventana-datos-laborales')
</div>
