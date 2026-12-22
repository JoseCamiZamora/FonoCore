{{-- Ventana para poner una cita en una hora libre (App\Livewire\Agenda\AgendaHorasLibres). --}}
<flux:modal wire:model="mostrarAgendar" class="w-full max-w-2xl">
    @if ($mostrarAgendar && $horaLibre !== '')
        <div class="flex flex-col gap-5">
            <div>
                <flux:heading size="lg">Agendar el {{ \Carbon\CarbonImmutable::parse($horaLibre)->translatedFormat('l j \d\e F, H:i') }}</flux:heading>
                <flux:subheading>Elija a quién. En el paso siguiente confirma la cita.</flux:subheading>
            </div>

            <flux:input wire:model.live.debounce.300ms="buscarOrden" icon="magnifying-glass" aria-label="Buscar orden" placeholder="Nombre, documento o número de orden" autocomplete="off" />

            <ul role="list" class="flex flex-col">
                @forelse ($this->ordenesPorAgendar as $orden)
                    <li wire:key="por-agendar-{{ $orden->id }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 py-3 dark:border-zinc-700">
                        <div class="min-w-0 flex-[1_1_220px]">
                            <div class="font-semibold">{{ $orden->paciente->nombre_completo }}</div>
                            <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ $orden->paciente->tipoDocumento->codigo }} {{ $orden->paciente->numero_documento }} · Orden {{ $orden->numero }} · {{ $orden->empresaConvenio?->razon_social ?? 'Independiente' }}</div>
                            <div class="text-sm">{{ $orden->examenes->map(fn ($e) => $e->tipoExamen->nombre)->join(', ', ' y ') }}</div>
                        </div>
                        <flux:button :href="$this->rutaParaAgendar($orden)" wire:navigate aria-label="Elegir a {{ $orden->paciente->nombre_completo }}, orden {{ $orden->numero }}">Elegir</flux:button>
                    </li>
                @empty
                    <li class="border-t border-zinc-200 py-4 dark:border-zinc-700">
                        <flux:text>{{ trim($buscarOrden) === '' ? 'Ninguna orden está esperando cita.' : 'Ninguna orden que espere cita coincide con la búsqueda.' }}</flux:text>
                    </li>
                @endforelse
            </ul>

            @can('viewAny', \App\Models\Paciente::class)
                <flux:text class="text-sm">
                    ¿No aparece? Primero necesita una orden: <flux:link :href="route('pacientes.index')" wire:navigate>búsquelo en Pacientes</flux:link> y créela desde su ficha.
                </flux:text>
            @endcan
        </div>
    @endif
</flux:modal>
