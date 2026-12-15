<div>
    @if ($this->ordenes->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-600">
            <flux:text>{{ $paciente->nombre_completo }} todavía no tiene órdenes.</flux:text>
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <table class="w-full min-w-[60rem] text-sm">
                <caption class="sr-only">Órdenes de {{ $paciente->nombre_completo }}</caption>
                <thead>
                    <tr class="text-start text-xs uppercase tracking-wide text-zinc-600 dark:text-zinc-300">
                        <th scope="col" class="px-4 py-3 text-start font-semibold">No. orden</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Fecha</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Evaluación</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Convenio</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Exámenes y citas</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Consentimiento</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->ordenes as $orden)
                        <tr wire:key="orden-{{ $orden->id }}">
                            <td class="px-4 py-3 font-semibold tabular-nums">{{ $orden->numero }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $orden->fecha->format('d/m/Y') }}</td>
                            <td class="px-4 py-3">{{ $orden->tipoEvaluacion->nombre }}</td>
                            <td class="px-4 py-3">
                                @if ($orden->empresaConvenio)
                                    {{ $orden->empresaConvenio->razon_social }}
                                    @if ($orden->empresa_usuaria_id !== $orden->empresa_convenio_id && $orden->empresaUsuaria)
                                        <span class="block text-xs text-zinc-600 dark:text-zinc-300">Usuaria: {{ $orden->empresaUsuaria->razon_social }}</span>
                                    @endif
                                @else
                                    <span class="text-zinc-600 dark:text-zinc-300">Independiente</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-col divide-y divide-zinc-100 dark:divide-zinc-800">
                                    @foreach ($this->porCita($orden) as ['cita' => $cita, 'examenes' => $examenes])
                                        <div wire:key="grupo-{{ $orden->id }}-{{ $cita->id ?? 'sin-cita' }}" class="flex flex-col gap-1 py-2 first:pt-0 last:pb-0">
                                            <div class="flex flex-wrap gap-1.5">
                                                @foreach ($examenes as $examen)
                                                    <flux:badge size="sm" :color="match ($examen->estado) { \App\Enums\EstadoExamen::Cerrado => 'green', \App\Enums\EstadoExamen::Aplazado => 'amber', default => 'zinc' }" wire:key="examen-{{ $examen->id }}">
                                                        {{ $examen->tipoExamen->nombre }} · {{ $examen->estado->etiqueta() }}
                                                    </flux:badge>
                                                    <x-enlace-historia :examen="$examen" size="xs" />
                                                    @if ($examen->quedoPendienteEnSuCita())
                                                        @can('cancelar', \App\Models\Examen::class)
                                                            <flux:button size="xs" variant="ghost" wire:click="abrirSacarExamen({{ $examen->id }})">Otra fecha o cancelar</flux:button>
                                                        @endcan
                                                    @endif
                                                @endforeach
                                            </div>
                                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                                @if ($cita === null || $cita->estado === \App\Enums\EstadoCita::Incumplida)
                                                    <span class="text-zinc-600 dark:text-zinc-300">{{ $cita === null ? 'Sin cita' : 'No llegó a la cita del '.$cita->inicio->format('d/m/Y H:i') }}</span>
                                                    @if ($examenes->contains(fn ($e) => $e->sePuedeAgendar()))
                                                        @can('create', \App\Models\Cita::class)
                                                            <flux:link :href="route('pacientes.ordenes.agendar', ['paciente' => $paciente, 'orden' => $orden])" wire:navigate class="text-sm font-semibold">Agendar</flux:link>
                                                        @endcan
                                                        @can('cancelar', \App\Models\Examen::class)
                                                            <flux:button size="xs" variant="ghost" wire:click="abrirCancelarExamenes({{ $orden->id }})">Cancelar examen</flux:button>
                                                        @endcan
                                                    @endif
                                                    @foreach ($examenes->whereNotNull('motivo_cancelacion') as $examen)
                                                        <span wire:key="motivo-{{ $examen->id }}" class="w-full text-zinc-600 dark:text-zinc-300">{{ $examen->tipoExamen->nombre }}, cancelado: {{ $examen->motivo_cancelacion }}</span>
                                                    @endforeach
                                                @elseif ($cita->estado === \App\Enums\EstadoCita::Cancelada)
                                                    <span class="text-zinc-600 dark:text-zinc-300">Cita del {{ $cita->inicio->format('d/m/Y H:i') }} cancelada: {{ $cita->motivo_cancelacion }}</span>
                                                @else
                                                    <span class="tabular-nums"><span class="font-semibold">{{ $cita->inicio->translatedFormat('D d/m/Y · H:i') }}</span> · {{ $cita->profesional->usuario->name }}</span>
                                                    @if ($cita->sePuedeCambiar())
                                                        @can('update', $cita)
                                                            <flux:link :href="route('pacientes.ordenes.reprogramar', ['paciente' => $paciente, 'orden' => $orden, 'cita' => $cita])" wire:navigate class="text-sm font-semibold">Cambiar hora</flux:link>
                                                            <flux:button size="xs" variant="ghost" wire:click="abrirCancelar({{ $cita->id }})">Cancelar cita</flux:button>
                                                        @endcan
                                                    @endif
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @php($consentimiento = route('pacientes.ordenes.consentimiento', ['paciente' => $paciente, 'orden' => $orden]))
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($orden->tieneConsentimiento())
                                        <flux:badge size="sm" color="green">Firmado {{ $orden->consentimientos->first()->firmado_en->timezone(config('app.timezone'))->format('d/m/Y') }}</flux:badge>
                                        <flux:link :href="$consentimiento" wire:navigate class="text-sm">Ver</flux:link>
                                    @else
                                        <flux:badge size="sm" color="amber">Pendiente</flux:badge>
                                        @can('create', \App\Models\Consentimiento::class)
                                            <flux:link :href="$consentimiento" wire:navigate class="text-sm font-semibold">Firmar</flux:link>
                                        @else
                                            <flux:link :href="$consentimiento" wire:navigate class="text-sm">Ver</flux:link>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('livewire.agenda.ventana-cancelar')
    @include('livewire.agenda.ventana-cancelar-examenes')
    @include('livewire.agenda.ventana-sacar-examen')
</div>
