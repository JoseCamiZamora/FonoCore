<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Agenda</flux:heading>
            <flux:subheading>Las citas y las horas libres. Elija una cita para {{ $this->verTodas() ? 'cambiar su hora o su estado' : 'abrir la historia o cambiar su estado' }}, o una hora libre para agendar.</flux:subheading>
        </div>
        @if ($misHoras)
            <flux:button icon="clock" :href="$misHoras" wire:navigate>Publicar o editar mis horas</flux:button>
        @endif
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif
    @error('examen')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror
    @if ($errors->has('cita') && ! $mostrarCancelar)
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$errors->first('cita')" />
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <flux:button icon="chevron-left" wire:click="anterior" :aria-label="$semanal ? 'Semana anterior' : 'Día anterior'" />
            <span class="px-1 text-sm font-semibold first-letter:uppercase" aria-live="polite">{{ $titulo }}</span>
            <flux:button icon="chevron-right" wire:click="siguiente" :aria-label="$semanal ? 'Semana siguiente' : 'Día siguiente'" />
            <flux:button wire:click="irAHoy">Hoy</flux:button>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            @if ($this->profesionales->count() > 1)
                <flux:select wire:model.live="profesionalId" aria-label="Profesional" class="min-w-56">
                    @foreach ($this->profesionales as $opcion)
                        <flux:select.option :value="$opcion->id" :selected="$opcion->id === $this->profesional?->id">{{ $opcion->usuario->name }}{{ $opcion->activo ? '' : ' (inactiva)' }}</flux:select.option>
                    @endforeach
                </flux:select>
            @elseif ($this->verTodas() && $this->profesional)
                <flux:text class="text-sm">{{ $this->profesional->usuario->name }}</flux:text>
            @endif
            <div role="group" aria-label="Vista" class="flex gap-1 rounded-lg bg-zinc-200 p-1 dark:bg-zinc-700">
                @foreach (['dia' => 'Día', 'semana' => 'Semana'] as $valor => $texto)
                    <button
                        type="button"
                        wire:click="cambiarVista('{{ $valor }}')"
                        aria-pressed="{{ $semanal === ($valor === 'semana') ? 'true' : 'false' }}"
                        @class(['min-h-9 rounded-md px-4 text-sm font-semibold', 'bg-white dark:bg-zinc-900' => $semanal === ($valor === 'semana')])
                    >{{ $texto }}</button>
                @endforeach
            </div>
        </div>
    </div>

    @if ($this->profesional === null)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="No hay agenda para mostrar: faltan los datos profesionales. Pídale al administrador que los registre en Configuración › Profesionales." />
    @elseif ($semanal)
        @if ($nadaPublicado)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-zinc-300 px-5 py-4 dark:border-zinc-600">
                <flux:text>{{ $dias[0]->isBefore(today()) ? 'No tiene más horas publicadas esta semana.' : 'No tiene horas publicadas esta semana.' }}</flux:text>
                <flux:button variant="primary" icon="clock" :href="reset($porPublicar)" wire:navigate>Publicar horas</flux:button>
            </div>
        @endif
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="grid min-w-[58rem] auto-cols-fr grid-flow-col items-start gap-3">
                @foreach ($dias as $dia)
                    @php($clave = $dia->format('Y-m-d'))
                    <div wire:key="dia-{{ $clave }}" class="flex min-w-0 flex-col gap-2">
                        <h2 @class(['border-b-2 pb-2 text-sm font-semibold first-letter:uppercase', 'border-accent' => $dia->isToday(), 'border-zinc-200 dark:border-zinc-700' => ! $dia->isToday()])>
                            {{ $dia->translatedFormat('l j') }}@if ($dia->isToday())<span class="sr-only"> (hoy)</span>@endif
                        </h2>
                        @forelse ($porDia[$clave] ?? [] as ['inicio' => $inicio, 'cita' => $cita])
                            @if ($cita === null)
                                @include('livewire.agenda.hora-libre', ['compacta' => true])
                                @continue
                            @endif
                            <button type="button" wire:key="cita-{{ $cita->id }}" wire:click="abrir({{ $cita->id }})" class="flex flex-col gap-1 rounded-lg border border-zinc-200 p-2.5 text-start text-xs hover:border-accent dark:border-zinc-700">
                                <span class="text-sm font-semibold tabular-nums">{{ $cita->inicio->format('H:i') }}</span>
                                <span class="font-semibold">{{ $cita->orden->paciente->nombre_completo }}</span>
                                <span class="text-zinc-600 dark:text-zinc-300">Orden {{ $cita->orden->numero }} · {{ $cita->orden->empresaConvenio?->razon_social ?? 'Independiente' }}</span>
                                @forelse ($cita->examenes as $examen)
                                    <span>{{ $examen->tipoExamen->nombre }}: <strong>{{ $examen->estado->etiqueta() }}</strong></span>
                                @empty
                                    <strong>{{ $cita->estado->etiqueta() }}</strong>
                                @endforelse
                            </button>
                        @empty
                            <flux:text class="py-2 text-sm">{{ isset($porPublicar[$clave]) ? 'Sin horas publicadas' : 'Sin citas' }}</flux:text>
                        @endforelse
                        @if (isset($porPublicar[$clave]) && ! $nadaPublicado)
                            <flux:button size="sm" :href="$porPublicar[$clave]" wire:navigate aria-label="Publicar horas el {{ $dia->translatedFormat('l j') }}">Publicar horas</flux:button>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @elseif ($porDia->isEmpty())
        <div class="flex flex-col items-center gap-4 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-600">
            @if ($porPublicar !== [])
                <flux:text>No tiene horas publicadas este día.</flux:text>
                <flux:button variant="primary" icon="clock" :href="reset($porPublicar)" wire:navigate>Publicar horas</flux:button>
            @else
                <flux:text>No hay citas este día.</flux:text>
            @endif
        </div>
    @else
        @if ($citas->isEmpty())
            <flux:text>No hay citas este día. Elija una hora libre para agendar.</flux:text>
        @endif
        <div @class(['grid items-start gap-5', 'lg:grid-cols-[3fr_2fr]' => $elegida])>
            <ul class="flex flex-col gap-2" role="list">
                @foreach ($porDia->first() as ['inicio' => $inicio, 'cita' => $cita])
                    @if ($cita === null)
                        <li wire:key="libre-{{ $inicio->format('Hi') }}">@include('livewire.agenda.hora-libre', ['compacta' => false])</li>
                        @continue
                    @endif
                    <li wire:key="cita-{{ $cita->id }}">
                        <button
                            type="button"
                            wire:click="$set('citaId', {{ $cita->id }})"
                            aria-pressed="{{ $elegida?->id === $cita->id ? 'true' : 'false' }}"
                            @class([
                                'flex w-full flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border-2 bg-white px-4 py-3 text-start dark:bg-zinc-900',
                                'border-accent' => $elegida?->id === $cita->id,
                                'border-zinc-200 hover:border-accent/50 dark:border-zinc-700' => $elegida?->id !== $cita->id,
                            ])
                        >
                            <span class="w-14 font-bold tabular-nums">{{ $cita->inicio->format('H:i') }}</span>
                            <span class="flex min-w-48 flex-1 flex-col">
                                <span class="font-semibold">{{ $cita->orden->paciente->nombre_completo }}</span>
                                <span class="text-sm text-zinc-600 dark:text-zinc-300">Orden {{ $cita->orden->numero }} · {{ $cita->orden->empresaConvenio?->razon_social ?? 'Independiente' }}</span>
                            </span>
                            <span class="flex flex-col items-start gap-1">
                                @forelse ($cita->examenes as $examen)
                                    <x-estado-examen :examen="$examen" />
                                @empty
                                    <flux:badge size="sm" color="red">{{ $cita->estado->etiqueta() }}</flux:badge>
                                @endforelse
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>

            @if ($elegida)
                @php($paciente = $elegida->orden->paciente)
                <aside aria-label="Cita elegida" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                    <div>
                        <flux:text class="text-sm tabular-nums">{{ $elegida->inicio->format('H:i') }} a {{ $elegida->fin->format('H:i') }}</flux:text>
                        <flux:heading size="lg" level="2">{{ $paciente->nombre_completo }}</flux:heading>
                        <flux:text class="text-sm">{{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }}@if ($paciente->edad() !== null) · {{ $paciente->edad() }} años @endif</flux:text>
                    </div>

                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                        <dt class="text-zinc-600 dark:text-zinc-300">Orden</dt><dd class="font-semibold tabular-nums">{{ $elegida->orden->numero }}</dd>
                        <dt class="text-zinc-600 dark:text-zinc-300">Convenio</dt><dd>{{ $elegida->orden->empresaConvenio?->razon_social ?? 'Independiente' }}</dd>
                        <dt class="text-zinc-600 dark:text-zinc-300">Teléfono</dt><dd class="tabular-nums">{{ $paciente->telefono ?? '—' }}</dd>
                        <dt class="text-zinc-600 dark:text-zinc-300">Consentimiento</dt>
                        <dd class="flex flex-wrap items-center gap-2">
                            {{ $elegida->orden->tieneConsentimiento() ? 'Firmado' : 'Pendiente' }}
                            @if (! $elegida->orden->tieneConsentimiento())
                                @can('create', \App\Models\Consentimiento::class)
                                    <flux:link :href="route('pacientes.ordenes.consentimiento', ['paciente' => $paciente, 'orden' => $elegida->orden])" wire:navigate class="text-sm">Firmar</flux:link>
                                @endcan
                            @endif
                        </dd>
                    </dl>

                    <div class="flex flex-col items-start gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                        @forelse ($elegida->examenes as $examen)
                            <div wire:key="historia-{{ $examen->id }}" class="flex min-h-9 w-full flex-wrap items-center justify-between gap-2">
                                <x-estado-examen :examen="$examen" />
                                @if ($examen->estado === \App\Enums\EstadoExamen::Asignado)
                                    @can('diligenciar', $examen)
                                        <flux:button size="sm" variant="primary" wire:click="abrirHistoria({{ $elegida->id }}, {{ $examen->id }})">Abrir historia</flux:button>
                                    @endcan
                                @else
                                    <x-enlace-historia :examen="$examen" />
                                @endif
                                @if ($examen->quedoPendienteEnSuCita())
                                    @can('cancelar', \App\Models\Examen::class)
                                        <flux:button size="sm" variant="ghost" wire:click="abrirSacarExamen({{ $examen->id }})">Otra fecha o cancelar</flux:button>
                                    @endcan
                                @endif
                            </div>
                        @empty
                            <flux:text class="text-sm">No se presentó. Los exámenes se volvieron a agendar en otra cita.</flux:text>
                        @endforelse
                    </div>

                    <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                        @can('update', $elegida)
                            @if ($elegida->sePuedeMarcarIncumplida())
                                <flux:button size="sm" wire:click="noSePresento({{ $elegida->id }})" wire:confirm="¿Marcar que {{ $paciente->nombre_completo }} no se presentó?">No se presentó</flux:button>
                            @endif
                            @if ($elegida->sePuedeCambiar())
                                <flux:button size="sm" :href="route('pacientes.ordenes.reprogramar', ['paciente' => $paciente, 'orden' => $elegida->orden, 'cita' => $elegida])" wire:navigate>Cambiar hora</flux:button>
                                <flux:button size="sm" variant="ghost" wire:click="abrirCancelar({{ $elegida->id }})">Cancelar cita</flux:button>
                            @elseif ($elegida->examenes->contains(fn ($e) => $e->sePuedeAgendar()))
                                <flux:button size="sm" variant="primary" :href="route('pacientes.ordenes.agendar', ['paciente' => $paciente, 'orden' => $elegida->orden])" wire:navigate>Volver a agendar</flux:button>
                            @endif
                        @endcan
                        <flux:link :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate class="text-sm">Ver la ficha</flux:link>
                    </div>
                </aside>
            @endif
        </div>
    @endif

    @include('livewire.agenda.ventana-agendar')
    @include('livewire.agenda.ventana-cancelar')
    @include('livewire.agenda.ventana-sacar-examen')
</div>
