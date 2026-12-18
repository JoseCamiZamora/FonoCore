<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <flux:link :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate>← Volver a la ficha del paciente</flux:link>

    <div>
        <flux:heading size="xl" level="1">{{ $cita ? 'Cambiar la hora de la cita' : 'Agendar cita' }}</flux:heading>
        <flux:subheading>
            {{ $paciente->nombre_completo }} · {{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }} · Orden {{ $orden->numero }} · {{ $orden->empresaConvenio?->razon_social ?? 'Independiente' }}
        </flux:subheading>
    </div>

    @error('cita')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror

    <section aria-label="Qué y con quién" class="grid gap-6 rounded-xl border border-zinc-200 bg-white p-6 sm:grid-cols-2 dark:border-zinc-700 dark:bg-zinc-900">
        @if ($cita)
            <div class="flex flex-col gap-1 text-sm">
                <span class="text-zinc-600 dark:text-zinc-300">Cita actual</span>
                <span class="font-semibold first-letter:uppercase">{{ $cita->cuando() }}</span>
                <span>{{ $nombresExamenes }}</span>
            </div>
        @else
            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-medium">Exámenes de esta cita</legend>
                @if ($this->porAgendar->isEmpty())
                    <flux:text class="text-sm">Los exámenes de esta orden ya tienen cita (quizá se agendaron en otra ventana). Vuelva a la ficha para verla.</flux:text>
                @endif
                @foreach ($this->porAgendar as $examen)
                    <flux:checkbox wire:key="examen-{{ $examen->id }}" wire:model.live="examenes" :value="$examen->id" :label="$examen->tipoExamen->nombre" />
                @endforeach
                @if ($this->porAgendar->count() > 1)
                    <flux:text class="text-sm">Caben en una sola cita. El que desmarque queda sin cita, para agendarlo después.</flux:text>
                @endif
                <flux:error name="examenes" />
            </fieldset>
        @endif

        <div class="flex flex-col gap-2">
            <flux:select wire:model.live="profesionalId" label="Profesional" required>
                <flux:select.option value="">Elija…</flux:select.option>
                @foreach ($this->profesionales as $profesional)
                    <flux:select.option :value="$profesional->id">{{ $profesional->usuario->name }} · {{ $profesional->especialidad }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="profesional" />
        </div>
    </section>

    <section aria-label="Horas libres" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            @include('livewire.agenda.semana')
            <flux:text class="text-sm">Solo se muestran las horas libres</flux:text>
        </div>

        @if (! $profesionalId)
            <flux:text>Elija la profesional para ver sus horas libres.</flux:text>
        @elseif ($libres === [] && $this->puedeAbrirAgenda)
            <div class="flex flex-col items-center gap-4 rounded-lg border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-600">
                <flux:text>No tiene horas libres en esta semana.</flux:text>
                <flux:button variant="primary" icon="calendar-days" :href="$abrirAgenda" wire:navigate>Abrir agenda</flux:button>
            </div>
        @elseif ($libres === [])
            <flux:callout icon="information-circle" heading="No hay horas libres en esta semana. Pruebe con la siguiente o pídale a la profesional que publique más horas." />
        @else
            <div class="overflow-x-auto p-1">
                <div class="grid min-w-[48rem] auto-cols-fr grid-flow-col items-start gap-3">
                    @foreach ($dias as $dia)
                        <div wire:key="dia-{{ $dia->format('Y-m-d') }}" class="flex flex-col gap-2">
                            <h2 class="border-b-2 border-zinc-200 pb-2 text-sm font-semibold first-letter:uppercase dark:border-zinc-700">{{ $dia->translatedFormat('l j') }}</h2>
                            @forelse ($libres[$dia->format('Y-m-d')] ?? [] as $bloque)
                                @php($valor = $bloque->inicio->format('Y-m-d H:i'))
                                <button
                                    type="button"
                                    wire:key="hora-{{ $valor }}"
                                    wire:click="elegir('{{ $valor }}')"
                                    aria-pressed="{{ $inicio === $valor ? 'true' : 'false' }}"
                                    aria-label="{{ $bloque->inicio->translatedFormat('l j \d\e F, H:i') }}"
                                    @class([
                                        'min-h-11 rounded-lg border text-sm font-semibold tabular-nums',
                                        'border-accent bg-accent text-accent-foreground' => $inicio === $valor,
                                        'border-accent/40 text-accent-content hover:bg-accent/5' => $inicio !== $valor,
                                    ])
                                >{{ $bloque->inicio->format('H:i') }}</button>
                            @empty
                                <flux:text class="py-2 text-sm">Sin horas libres</flux:text>
                            @endforelse
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 bg-white px-6 py-4 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="min-w-64 flex-1">
            <p role="status" class="text-sm font-semibold tabular-nums">
                @if ($nombresExamenes === '' && ! $cita && $this->porAgendar->isEmpty())
                    No queda nada por agendar en esta orden.
                @elseif ($nombresExamenes === '')
                    Elija al menos un examen.
                @elseif ($elegida === null)
                    {{ $nombresExamenes }} · elija una hora
                @else
                    {{ $nombresExamenes }} · {{ $elegida }}
                @endif
            </p>
            <flux:error name="inicio" />
        </div>
        <div class="flex flex-wrap gap-3">
            <flux:button :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate>Volver</flux:button>
            <flux:button variant="primary" wire:click="guardar" wire:loading.attr="disabled" wire:target="guardar" :disabled="$nombresExamenes === '' || $elegida === null">
                {{ $cita ? 'Guardar la hora nueva' : 'Agendar cita' }}
            </flux:button>
        </div>
    </div>
</div>
