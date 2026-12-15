{{-- Datos del paciente y de la orden que hereda la historia (EncabezadoHistoria). --}}
<details class="group rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
    <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-6 py-3 text-sm font-semibold">Datos del trabajador y de la orden <flux:icon.chevron-down variant="mini" class="transition-transform group-open:rotate-180" /></summary>
    <div class="flex flex-col gap-5 border-t border-zinc-200 px-6 py-5 dark:border-zinc-700">
        @foreach ($encabezado as $grupo)
            <section class="flex flex-col gap-3">
                <flux:heading level="3">{{ $grupo['titulo'] }}</flux:heading>
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($grupo['datos'] as $dato)
                        <div>
                            <dt class="text-xs text-zinc-600 dark:text-zinc-300">{{ $dato['etiqueta'] }}</dt>
                            <dd class="text-sm font-medium break-words">{{ $dato['valor'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
        @if ($editable ?? false)
            <div class="flex flex-wrap gap-3">
                @can('update', $examen->orden->paciente)
                    <flux:button size="sm" x-on:click="salir('{{ route('pacientes.editar', $examen->orden->paciente) }}')">Editar paciente</flux:button>
                @endcan
                <flux:button size="sm" wire:click="abrirDatosLaborales">Editar datos laborales</flux:button>
            </div>
        @endif
    </div>
</details>
