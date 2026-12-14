<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Buscar órdenes</flux:heading>
        <flux:subheading>Todas las órdenes, también las cerradas, canceladas y antiguas.</flux:subheading>
    </div>

    <form wire:submit="buscar" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <flux:input wire:model="trabajador" type="search" label="Trabajador o documento" />
            <flux:input wire:model="numero" label="No. de orden" inputmode="numeric" placeholder="Por ejemplo, 124" />
            <flux:select wire:model="evaluacion" label="Tipo de evaluación">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($evaluaciones as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="convenio" label="Convenio">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($convenios as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->razon_social }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="usuaria" label="Empresa usuaria">
                <flux:select.option value="">Todas</flux:select.option>
                @foreach ($usuarias as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->razon_social }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="examen" label="Examen">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($tiposExamen as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="estado" label="Estado del examen">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($estados as $opcion)
                    <flux:select.option :value="$opcion->value">{{ $opcion->etiqueta() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="desde" type="date" label="Fecha desde" />
            <flux:input wire:model="hasta" type="date" label="Fecha hasta" />
        </div>
        <div class="flex flex-wrap justify-end gap-3">
            <flux:button wire:click="limpiar">Limpiar filtros</flux:button>
            <flux:button type="submit" variant="primary" icon="magnifying-glass">Buscar</flux:button>
        </div>
    </form>

    <p role="status" class="text-sm font-semibold">
        {{ $this->ordenes->total() }} {{ $this->ordenes->total() === 1 ? 'orden encontrada' : 'órdenes encontradas' }}
    </p>

    <flux:table :paginate="$this->ordenes">
        <flux:table.columns>
            <flux:table.column>Orden</flux:table.column>
            <flux:table.column>Trabajador</flux:table.column>
            <flux:table.column>Evaluación</flux:table.column>
            <flux:table.column>Convenio y usuaria</flux:table.column>
            <flux:table.column>Exámenes</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->ordenes as $orden)
                <flux:table.row :key="$orden->id">
                    <flux:table.cell class="tabular-nums">
                        <span class="block font-semibold">{{ $orden->numero }}</span>{{ $orden->fecha->format('d/m/Y') }}
                    </flux:table.cell>
                    <flux:table.cell>
                        <span class="block font-semibold">{{ $orden->paciente->nombre_completo }}</span>
                        <span class="tabular-nums">{{ $orden->paciente->tipoDocumento->codigo }} {{ $orden->paciente->numero_documento }}</span>
                    </flux:table.cell>
                    <flux:table.cell>{{ $orden->tipoEvaluacion->nombre }}</flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        {{ $orden->empresaConvenio?->razon_social ?? 'Independiente' }}
                        @if ($orden->empresaUsuaria && $orden->empresa_usuaria_id !== $orden->empresa_convenio_id)
                            <span class="block text-xs">Usuaria: {{ $orden->empresaUsuaria->razon_social }}</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-col items-start gap-1">
                            @foreach ($orden->examenes as $fila)
                                <x-estado-examen :examen="$fila" wire:key="examen-{{ $fila->id }}" />
                            @endforeach
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" :href="route('pacientes.editar', ['paciente' => $orden->paciente, 'seccion' => 'ordenes'])" wire:navigate>Ver</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">Ninguna orden coincide con los filtros.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
