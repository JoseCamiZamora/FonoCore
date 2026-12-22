<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <flux:link :href="route('agenda.index', ['vista' => 'semana', 'semana' => $dias[0]->format('Y-m-d')])" wire:navigate>← Volver a la agenda</flux:link>

    <div>
        <flux:heading size="xl" level="1">Mi disponibilidad</flux:heading>
        <flux:subheading>Publique las horas en que atiende. Solo en ellas se pueden poner citas.</flux:subheading>
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif

    @if ($this->volverAAgendar)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-accent/40 bg-accent/5 px-5 py-4">
            <flux:text>Publique sus horas y vuelva para terminar de agendar la cita.</flux:text>
            <flux:button size="sm" :href="$this->volverAAgendar" wire:navigate>Volver a agendar la cita</flux:button>
        </div>
    @endif

    @if (! $puedePublicar)
        <flux:callout variant="warning" icon="exclamation-triangle">
            <flux:callout.heading>No puede publicar horas todavía</flux:callout.heading>
            <flux:callout.text>Faltan sus datos profesionales o están inactivos. Pídale al administrador que los registre en Configuración › Profesionales.</flux:callout.text>
        </flux:callout>
    @else
        <form wire:submit="publicar" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading size="lg" level="2">Publicar un espacio</flux:heading>

            @include('livewire.agenda.campos-espacio', ['campo' => 'form'])

            <flux:checkbox wire:model.live="form.repite" label="Repetir en otros días, a la misma hora" />
            @if ($form->repite)
                <div class="flex flex-wrap items-start gap-x-10 gap-y-5">
                    <div class="w-full max-w-xs">
                        <flux:input wire:model.live.blur="form.repetir_hasta" type="date" label="Repetir hasta" required :min="$form->fecha" />
                    </div>
                    <flux:checkbox.group wire:model.live="form.dias" label="Qué días" description="Se publica cada día marcado entre las dos fechas.">
                        <div class="flex flex-wrap gap-x-5 gap-y-3">
                            @foreach ($dias as $dia)
                                <flux:checkbox wire:key="repetir-{{ $dia->dayOfWeekIso }}" :value="$dia->dayOfWeekIso" :label="ucfirst($dia->translatedFormat('l'))" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                </div>
                @if ($festivos = $form->festivos())
                    <flux:checkbox
                        wire:model.live="form.incluir_festivos"
                        label="Publicar también los festivos"
                        description="Si no la marca, no se publican: {{ implode(', ', $festivos) }}."
                    />
                @endif
            @endif

            <div class="flex flex-wrap items-center justify-between gap-4 border-t border-zinc-200 pt-5 dark:border-zinc-700">
                <p class="min-w-64 flex-1 text-sm tabular-nums" role="status">{{ $form->resumen($this->profesional) }}</p>
                <flux:button type="submit" variant="primary">Publicar</flux:button>
            </div>
        </form>
    @endif

    <section aria-label="Semana" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            @include('livewire.agenda.semana')
            <div class="flex gap-4 text-sm" aria-hidden="true">
                <span class="flex items-center gap-2"><span class="size-3.5 rounded border border-dashed border-zinc-500"></span>Libre</span>
                <span class="flex items-center gap-2"><span class="size-3.5 rounded bg-accent"></span>Con cita</span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <div class="grid min-w-[58rem] auto-cols-fr grid-flow-col items-start gap-3">
                @foreach ($dias as $dia)
                    <div wire:key="dia-{{ $dia->format('Y-m-d') }}" class="flex min-w-0 flex-col gap-3">
                        <h3 @class(['border-b-2 pb-2 text-sm font-semibold first-letter:uppercase', 'border-accent' => $dia->isToday(), 'border-zinc-200 dark:border-zinc-700' => ! $dia->isToday()])>
                            {{ $dia->translatedFormat('l j') }}@if ($dia->isToday())<span class="sr-only"> (hoy)</span>@endif
                        </h3>

                        @forelse ($porDia[$dia->format('Y-m-d')] ?? [] as ['espacio' => $espacio, 'filas' => $filas])
                            <div wire:key="espacio-{{ $espacio->id }}" class="flex flex-col gap-1.5 rounded-lg border border-zinc-200 p-2.5 dark:border-zinc-700">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-semibold tabular-nums">{{ $espacio->inicio->format('H:i') }} – {{ $espacio->fin->format('H:i') }}</span>
                                    @if ($puedePublicar && $espacio->fin->isFuture())
                                        <flux:button size="xs" variant="ghost" wire:click="editar({{ $espacio->id }})" aria-label="Editar {{ $espacio->inicio->translatedFormat('l j') }} de {{ $espacio->inicio->format('H:i') }} a {{ $espacio->fin->format('H:i') }}">Editar</flux:button>
                                    @endif
                                </div>
                                @foreach ($filas as $fila)
                                    @if ($fila['cita'])
                                        <div class="rounded-md bg-accent px-2 py-1.5 text-xs text-accent-foreground">
                                            <span class="font-semibold tabular-nums">{{ $fila['hora'] }}</span>
                                            {{ $fila['cita']->orden->paciente->nombre_completo }}
                                            <span class="block">{{ $fila['cita']->examenes->map(fn ($e) => $e->tipoExamen->nombre)->join(', ', ' y ') }}</span>
                                        </div>
                                    @else
                                        <div class="rounded-md border border-dashed border-zinc-400 px-2 py-1.5 text-xs text-zinc-700 dark:text-zinc-300">
                                            <span class="font-semibold tabular-nums">{{ $fila['hora'] }}</span> Libre
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        @empty
                            <flux:text class="py-2 text-sm">Sin horas publicadas</flux:text>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <flux:modal wire:model="mostrarEdicion" class="w-full max-w-3xl">
        <form wire:submit="actualizar" class="flex flex-col gap-6">
            <div>
                <flux:heading size="lg">Editar espacio</flux:heading>
                <flux:subheading>Las citas que ya tiene no se mueven: deben caber en el horario nuevo.</flux:subheading>
            </div>

            @include('livewire.agenda.campos-espacio', ['campo' => 'edicion'])
            <p class="text-sm tabular-nums" role="status">{{ $edicion->resumen($this->profesional) }}</p>
            <flux:error name="disponibilidad" />

            <div class="flex flex-wrap justify-between gap-3">
                <flux:button variant="danger" wire:click="quitar" wire:confirm="¿Quitar este espacio? Nadie podrá agendar en esas horas.">Quitar espacio</flux:button>
                <div class="flex gap-3">
                    <flux:modal.close><flux:button>Volver</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Guardar cambios</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
