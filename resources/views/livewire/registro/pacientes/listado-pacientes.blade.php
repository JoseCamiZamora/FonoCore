<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Pacientes</flux:heading>
            <flux:subheading>Busque por nombre o por número de documento.</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('create', \App\Models\ImportacionPacientes::class)
                <flux:button icon="arrow-up-tray" :href="route('pacientes.importar')" wire:navigate>
                    Importar desde Excel
                </flux:button>
            @endcan
            @can('create', \App\Models\Paciente::class)
                <flux:button variant="primary" icon="plus" :href="route('pacientes.registrar')" wire:navigate>
                    Registrar paciente
                </flux:button>
            @endcan
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <div class="w-full max-w-md">
            <flux:input
                wire:model.live.debounce.300ms="buscar"
                type="search"
                icon="magnifying-glass"
                placeholder="Nombre o número de documento"
                aria-label="Buscar paciente"
            />
        </div>
        @if ($incompletos || $this->totalIncompletos > 0)
            <flux:checkbox wire:model.live="incompletos" :label="'Solo registros incompletos ('.$this->totalIncompletos.')'" />
        @endif
        <flux:text>
            {{ $this->pacientes->total() }} {{ $this->pacientes->total() === 1 ? 'paciente' : 'pacientes' }}
        </flux:text>
    </div>

    <flux:table :paginate="$this->pacientes">
        <flux:table.columns>
            <flux:table.column>Documento</flux:table.column>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Edad</flux:table.column>
            <flux:table.column>Empresa actual</flux:table.column>
            <flux:table.column>Teléfono</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->pacientes as $paciente)
                <flux:table.row :key="$paciente->id">
                    <flux:table.cell class="tabular-nums">{{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }}</flux:table.cell>
                    <flux:table.cell variant="strong">
                        {{ $paciente->nombre_completo }}
                        @unless ($paciente->registro_completo)
                            <flux:badge size="sm" color="amber" class="ms-2">Incompleto</flux:badge>
                        @endunless
                    </flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $paciente->edad() !== null ? $paciente->edad().' años' : '—' }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($paciente->es_independiente)
                            <span class="text-zinc-600 dark:text-zinc-300">Independiente</span>
                        @else
                            {{ $paciente->empresa?->razon_social }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $paciente->telefono ?? '—' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @can('update', $paciente)
                            <flux:button size="sm" :href="route('pacientes.editar', $paciente)" wire:navigate>Abrir</flux:button>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">
                        @if (trim($buscar) !== '')
                            No hay pacientes que coincidan con «{{ $buscar }}».
                        @else
                            Aún no hay pacientes registrados.
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
