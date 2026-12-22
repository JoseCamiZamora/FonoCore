<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Exámenes cerrados</flux:heading>
        <flux:subheading>Por fecha de cierre. No muestra resultados ni contenido clínico.</flux:subheading>
    </div>

    <form wire:submit="buscar" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <flux:input wire:model="desde" type="date" label="Cerrados desde" />
            <flux:input wire:model="hasta" type="date" label="Hasta" />
            <flux:select wire:model="examen" label="Examen">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($tiposExamen as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="convenio" label="Convenio">
                <flux:select.option value="">Todos</flux:select.option>
                <flux:select.option :value="\App\Support\Reportes\FiltroExamenesCerrados::INDEPENDIENTES">Independientes</flux:select.option>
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
        </div>
        <div class="flex flex-wrap justify-end gap-3">
            <flux:button wire:click="limpiar">Limpiar filtros</flux:button>
            <flux:button type="submit" variant="primary" icon="magnifying-glass">Buscar</flux:button>
        </div>
    </form>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <p role="status" class="text-sm font-semibold">{{ $this->examenes->total() }} {{ $this->examenes->total() === 1 ? 'examen' : 'exámenes' }}</p>
        @if ($this->examenes->total() > 0)
            <flux:button icon="arrow-down-tray" :href="route('reportes.examenes-cerrados.excel', $aplicados)">Exportar a Excel</flux:button>
        @endif
    </div>

    <flux:table :paginate="$this->examenes">
        <flux:table.columns>
            <flux:table.column>Cerrado</flux:table.column>
            <flux:table.column>Orden</flux:table.column>
            <flux:table.column>Trabajador</flux:table.column>
            <flux:table.column>Convenio y usuaria</flux:table.column>
            <flux:table.column>Examen</flux:table.column>
            <flux:table.column>Profesional</flux:table.column>
            @if ($veClinico)
                <flux:table.column align="end">Acciones</flux:table.column>
            @endif
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->examenes as $fila)
                @php($orden = $fila->orden)
                <flux:table.row :key="$fila->id">
                    <flux:table.cell class="tabular-nums">{{ $fila->cerrado_en?->timezone(config('app.timezone'))->format('d/m/Y') }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $orden->numero }}</flux:table.cell>
                    <flux:table.cell>
                        <div><flux:link :href="route('pacientes.editar', $orden->paciente)" wire:navigate class="font-semibold">{{ $orden->paciente->nombre_completo }}</flux:link></div>
                        <span class="tabular-nums">{{ $orden->paciente->tipoDocumento->codigo }} {{ $orden->paciente->numero_documento }}</span>
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        {{ $orden->empresaConvenio?->razon_social ?? 'Independiente' }}
                        @if ($orden->empresaUsuaria && $orden->empresa_usuaria_id !== $orden->empresa_convenio_id)
                            <span class="block text-xs">Usuaria: {{ $orden->empresaUsuaria->razon_social }}</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        {{ $fila->tipoExamen->nombre }}
                        <span class="block text-xs">{{ $orden->tipoEvaluacion->nombre }}</span>
                    </flux:table.cell>
                    <flux:table.cell>{{ $fila->profesional?->usuario->name }}</flux:table.cell>
                    @if ($veClinico)
                        <flux:table.cell align="end"><x-enlace-historia :examen="$fila" /></flux:table.cell>
                    @endif
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell :colspan="$veClinico ? 7 : 6">Ningún examen cerrado coincide con los filtros.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
