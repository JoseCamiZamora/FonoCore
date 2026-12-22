{{-- Inicio por permisos (HC-F5-06; maqueta aprobada el 17 de diciembre de 2026). Los datos vienen de ResumenInicio. --}}
@php
    $tarjeta = 'flex flex-col gap-1 rounded-xl border border-zinc-200 p-5 sm:px-6 dark:border-zinc-700';
    $renglon = 'flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-zinc-200 py-3.5 dark:border-zinc-700';
    $colorEstado = fn (\App\Enums\EstadoExamen $e) => match ($e) {
        \App\Enums\EstadoExamen::Cerrado => 'green',
        \App\Enums\EstadoExamen::EnProceso => 'blue',
        \App\Enums\EstadoExamen::NoSePresento, \App\Enums\EstadoExamen::Aplazado => 'amber',
        default => 'zinc',
    };
    $hoy = now()->translatedFormat('l j \d\e F');
@endphp
<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ $saludo }}</flux:heading>
            <flux:subheading>
                {{ ucfirst($hoy) }}
                @if ($citasDeHoy !== null)
                    · {{ $citasDeHoy->count() === 1 ? '1 cita hoy' : $citasDeHoy->count().' citas hoy' }}
                @elseif ($citasQueSiguen !== null)
                    · {{ match ($citasQueSiguen->count()) { 0 => 'no quedan citas hoy', 1 => 'queda 1 cita hoy', default => 'quedan '.$citasQueSiguen->count().' citas hoy' } }}
                @endif
            </flux:subheading>
        </div>
        <div class="flex flex-wrap gap-3">
            @if ($agendaDeTodas && $registraPacientes)
                <flux:button :href="route('pacientes.importar')" wire:navigate>Importar desde Excel</flux:button>
            @endif
            @if ($registraPacientes)
                <flux:button icon="plus" :variant="$profesional ? 'filled' : 'primary'" :href="route('pacientes.registrar')" wire:navigate>Registrar paciente</flux:button>
            @endif
        </div>
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif
    @foreach (['examen', 'cita'] as $campo)
        @error($campo)
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
        @enderror
    @endforeach

    @if ($agendaDeTodas && $buscaPacientes)
        <form wire:submit="buscarDocumento" class="flex flex-wrap items-end gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-5 sm:px-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="min-w-64 flex-1">
                <flux:input wire:model="documento" label="¿Llegó un paciente? Busque su documento" placeholder="Número de documento" inputmode="numeric" autocomplete="off" />
            </div>
            <flux:button type="submit" icon="magnifying-glass">Buscar</flux:button>
        </form>
    @endif

    @if ($profesional)
        @if ($citasPorResolver->isNotEmpty())
            <section class="{{ $tarjeta }} !border-amber-300 bg-amber-50 dark:!border-amber-800 dark:bg-amber-950" aria-labelledby="por-resolver">
                <div class="flex flex-wrap items-baseline justify-between gap-2 pb-2">
                    <div>
                        <flux:heading size="lg" level="2" id="por-resolver">Citas pasadas por resolver ({{ $citasPorResolver->count() }})</flux:heading>
                        <flux:text class="text-sm">Ya pasaron y sus exámenes siguen sin hacer. Diga qué ocurrió.</flux:text>
                    </div>
                    @if ($citasPorResolver->count() > 5)
                        <flux:link :href="route('agenda.pendientes', ['cita' => 'ya_paso'])" wire:navigate>Ver todas</flux:link>
                    @endif
                </div>
                @foreach ($citasPorResolver->take(5) as $cita)
                    <div wire:key="resolver-{{ $cita->id }}" class="{{ $renglon }} !border-amber-200 dark:!border-amber-900">
                        <div class="min-w-0 flex-[1_1_260px]">
                            <div class="font-semibold">{{ $cita->orden->paciente->nombre_completo }}</div>
                            <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ ucfirst($cita->inicio->translatedFormat('l j \d\e F, H:i')) }} · Orden {{ $cita->orden->numero }} · {{ $cita->examenes->where('estado', \App\Enums\EstadoExamen::Asignado)->map(fn ($e) => \App\Support\Inicio\ResumenInicio::nombreCorto($e))->join(', ', ' y ') }}</div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($cita->sePuedeCambiar())
                                @can('update', $cita)
                                    <flux:button size="sm" wire:click="noSePresento({{ $cita->id }})" wire:confirm="¿Marcar que {{ $cita->orden->paciente->nombre_completo }} no se presentó?">No se presentó</flux:button>
                                    <flux:button size="sm" :href="route('pacientes.ordenes.reprogramar', ['paciente' => $cita->orden->paciente_id, 'orden' => $cita->orden_id, 'cita' => $cita])" wire:navigate>Cambiar fecha</flux:button>
                                @endcan
                            @endif
                            {{-- Sí vino, o ya se hizo uno de los exámenes: se resuelve en la agenda, con la cita abierta. --}}
                            <flux:button size="sm" variant="ghost" :href="route('agenda.index', ['semana' => $cita->inicio->format('Y-m-d'), 'cita' => $cita->id])" wire:navigate aria-label="Ver en la agenda la cita de {{ $cita->orden->paciente->nombre_completo }}">Ver en la agenda</flux:button>
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        <div class="flex flex-wrap items-start gap-6">
            <section class="{{ $tarjeta }} min-w-0 flex-[2_1_560px]" aria-labelledby="citas-hoy">
                <div class="flex flex-wrap items-baseline justify-between gap-2 pb-2">
                    <flux:heading size="lg" level="2" id="citas-hoy">Sus citas de hoy</flux:heading>
                    <flux:link :href="route('agenda.index')" wire:navigate>Ver la agenda</flux:link>
                </div>
                @forelse ($citasDeHoy as $cita)
                    @php($paso = \App\Support\Inicio\ResumenInicio::pasoDeLaDoctora($cita))
                    <div wire:key="cita-{{ $cita->id }}" @class([$renglon, 'bg-accent/5 -mx-3 px-3 rounded-lg' => $paso['principal'] ?? false])>
                        <strong class="w-12 text-base tabular-nums">{{ $cita->inicio->format('H:i') }}</strong>
                        <div class="min-w-0 flex-[1_1_150px]">
                            <div class="font-semibold">{{ $cita->orden->paciente->nombre_completo }}</div>
                            <div class="text-sm text-zinc-600 dark:text-zinc-300">Orden {{ $cita->orden->numero }}</div>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($cita->examenes as $examen)
                                <flux:badge size="sm" :color="$colorEstado($examen->estado)">{{ \App\Support\Inicio\ResumenInicio::nombreCorto($examen) }} · {{ $examen->estado->etiqueta() }}</flux:badge>
                            @endforeach
                            @if ($cita->estado === \App\Enums\EstadoCita::Incumplida)
                                <flux:badge size="sm" color="amber">No se presentó</flux:badge>
                            @elseif (($paso['texto'] ?? '') === 'Firmar')
                                <flux:badge size="sm" color="amber">Falta la firma</flux:badge>
                            @endif
                        </div>
                        <div class="flex min-w-32 justify-end">
                            @if ($paso && $paso['ruta'])
                                <flux:button :variant="$paso['principal'] ? 'primary' : 'filled'" :href="$paso['ruta']" wire:navigate>{{ $paso['texto'] }}</flux:button>
                            @elseif ($paso)
                                <flux:button wire:click="abrirHistoria({{ $cita->id }}, {{ $paso['examen'] }})">{{ $paso['texto'] }}</flux:button>
                            @endif
                        </div>
                    </div>
                @empty
                    <flux:text class="border-t border-zinc-200 py-4 dark:border-zinc-700">No tiene citas hoy.</flux:text>
                @endforelse
            </section>

            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-6">
                <section class="{{ $tarjeta }}" aria-labelledby="sin-cerrar">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 pb-2">
                        <flux:heading size="lg" level="2" id="sin-cerrar">Historias sin cerrar</flux:heading>
                        <flux:link :href="route('agenda.pendientes', ['pestana' => 'en_proceso'])" wire:navigate>Ver todas</flux:link>
                    </div>
                    @forelse ($sinCerrar->take(5) as $examen)
                        <div wire:key="abierta-{{ $examen->id }}" class="{{ $renglon }} justify-between">
                            <div class="min-w-0 flex-[1_1_160px]">
                                <div class="font-semibold">{{ $examen->orden->paciente->nombre_completo }}</div>
                                <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ \App\Support\Inicio\ResumenInicio::nombreCorto($examen) }} · abierta {{ $examen->iniciado_en?->diffForHumans() }}</div>
                            </div>
                            <flux:button :href="route('hc.diligenciar', $examen)" wire:navigate>Continuar</flux:button>
                        </div>
                    @empty
                        <flux:text class="border-t border-zinc-200 py-4 dark:border-zinc-700">Ninguna. Todo está cerrado.</flux:text>
                    @endforelse
                </section>

                <section class="{{ $tarjeta }}" aria-labelledby="proximos">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 pb-2">
                        <flux:heading size="lg" level="2" id="proximos">Próximos días</flux:heading>
                        <flux:link :href="route('agenda.disponibilidad')" wire:navigate>Mi disponibilidad</flux:link>
                    </div>
                    @foreach ($proximos as $dia)
                        <div wire:key="dia-{{ $dia['dia']->format('Ymd') }}" class="{{ $renglon }} justify-between">
                            <div class="min-w-0 flex-[1_1_160px]">
                                <div class="font-semibold">{{ ucfirst($dia['dia']->translatedFormat('l j')) }}</div>
                                <div class="text-sm text-zinc-600 dark:text-zinc-300">
                                    @if ($dia['publicadas'])
                                        {{ $dia['citas'] === 1 ? '1 cita' : $dia['citas'].' citas' }} · {{ $dia['libres'] === 1 ? '1 hora libre' : $dia['libres'].' horas libres' }}
                                    @else
                                        Sin horas publicadas
                                    @endif
                                </div>
                            </div>
                            @unless ($dia['publicadas'])
                                <flux:button :href="route('agenda.disponibilidad', ['semana' => $dia['dia']->format('Y-m-d')])" wire:navigate>Publicar horas</flux:button>
                            @endunless
                        </div>
                    @endforeach
                </section>
            </div>
        </div>
    @endif

    @if ($agendaDeTodas)
        <div class="flex flex-wrap items-start gap-6">
            <section class="{{ $tarjeta }} min-w-0 flex-[2_1_560px]" aria-labelledby="citas-siguen">
                <div class="flex flex-wrap items-baseline justify-between gap-2 pb-2">
                    <flux:heading size="lg" level="2" id="citas-siguen">Citas que siguen hoy</flux:heading>
                    <flux:link :href="route('agenda.index')" wire:navigate>Ver la agenda</flux:link>
                </div>
                @forelse ($citasQueSiguen as $cita)
                    @php($estado = \App\Support\Inicio\ResumenInicio::estadoParaRegistro($cita))
                    <div wire:key="sigue-{{ $cita->id }}" class="{{ $renglon }}">
                        <strong class="w-12 text-base tabular-nums">{{ $cita->inicio->format('H:i') }}</strong>
                        <div class="min-w-0 flex-[1_1_150px]">
                            <div class="font-semibold">{{ $cita->orden->paciente->nombre_completo }}</div>
                            <div class="text-sm text-zinc-600 dark:text-zinc-300">Orden {{ $cita->orden->numero }} · con {{ $cita->profesional->usuario->name }}</div>
                        </div>
                        <flux:badge size="sm" :color="$estado['color']">{{ $estado['estado'] }}</flux:badge>
                        <div class="flex min-w-28 justify-end">
                            @if ($estado['firmar'])
                                <flux:button variant="primary" :href="\App\Support\Inicio\ResumenInicio::rutaFirma($cita)" wire:navigate>Firmar</flux:button>
                            @else
                                <flux:button :href="route('pacientes.editar', ['paciente' => $cita->orden->paciente_id, 'seccion' => 'ordenes'])" wire:navigate>Ver ficha</flux:button>
                            @endif
                        </div>
                    </div>
                @empty
                    <flux:text class="border-t border-zinc-200 py-4 dark:border-zinc-700">No quedan citas hoy.</flux:text>
                @endforelse
            </section>

            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-6">
                <section class="{{ $tarjeta }}" aria-labelledby="por-resolver">
                    <flux:heading size="lg" level="2" id="por-resolver" class="pb-2">Por resolver</flux:heading>
                    @php($pendiente = fn (int $n, string $uno, string $varios) => $n === 1 ? $uno : str_replace(':n', (string) $n, $varios))
                    @foreach ([
                        [$porResolver['sin_cita'], $pendiente($porResolver['sin_cita'], '1 examen sin cita', ':n exámenes sin cita'), $porResolver['mas_antigua'] ? 'El más antiguo es de una orden del '.$porResolver['mas_antigua']->translatedFormat('j \d\e F') : '', 'Agendar', route('agenda.pendientes', ['cita' => 'sin_cita'])],
                        [$porResolver['no_se_presentaron'], $pendiente($porResolver['no_se_presentaron'], '1 paciente no se presentó', ':n pacientes no se presentaron'), 'Necesitan otra fecha', 'Ver', route('agenda.pendientes', ['pestana' => 'incumplidos'])],
                        [$porResolver['incompletos'], $pendiente($porResolver['incompletos'], '1 registro incompleto', ':n registros incompletos'), 'Sin foto u otros datos: no se les puede crear orden', 'Completar', route('pacientes.index', ['incompletos' => 1])],
                    ] as [$cuantos, $titulo, $detalle, $boton, $ruta])
                        @if ($cuantos > 0)
                            <div class="{{ $renglon }} justify-between">
                                <div class="min-w-0 flex-[1_1_160px]">
                                    <div class="font-semibold">{{ $titulo }}</div>
                                    <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ $detalle }}</div>
                                </div>
                                <flux:button :href="$ruta" wire:navigate>{{ $boton }}</flux:button>
                            </div>
                        @endif
                    @endforeach
                    @if ($porResolver['sin_cita'] + $porResolver['no_se_presentaron'] + $porResolver['incompletos'] === 0)
                        <flux:text class="border-t border-zinc-200 py-4 dark:border-zinc-700">Nada pendiente.</flux:text>
                    @endif
                </section>

                <section class="{{ $tarjeta }}" aria-labelledby="horas-libres">
                    <flux:heading size="lg" level="2" id="horas-libres" class="pb-2">Horas libres</flux:heading>
                    @foreach ($horasLibres as $dia)
                        <div class="{{ $renglon }}">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $dia['dia']->isToday() ? 'Hoy' : ucfirst($dia['dia']->translatedFormat('l j')) }}</div>
                                <div class="text-sm text-zinc-600 dark:text-zinc-300">
                                    @if ($dia['total'] === 0)
                                        Sin horas libres
                                    @else
                                        {{ implode(' · ', $dia['horas']) }}@if ($dia['total'] > count($dia['horas'])) · y {{ $dia['total'] - count($dia['horas']) }} más @endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </section>
            </div>
        </div>
    @endif

    @if (! $profesional && ! $agendaDeTodas)
        <flux:text>Use el menú para ir a lo que necesite.</flux:text>
    @endif
</div>
