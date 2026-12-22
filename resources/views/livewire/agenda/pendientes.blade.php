<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Pendientes</flux:heading>
        <flux:subheading>Exámenes sin cerrar de órdenes de los últimos {{ $dias }} días.</flux:subheading>
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif
    @foreach (['historia', 'cita'] as $campo)
        @error($campo)
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
        @enderror
    @endforeach

    <nav aria-label="Estado de los exámenes" class="flex flex-wrap gap-1 border-b border-zinc-200 dark:border-zinc-700">
        @foreach ($pestanas as $clave => $datos)
            <button
                type="button"
                wire:key="pestana-{{ $clave }}"
                wire:click="irA('{{ $clave }}')"
                @if ($pestana === $clave) aria-current="page" @endif
                @class([
                    'min-h-11 border-b-2 px-4 text-sm',
                    'border-accent font-semibold text-accent-content' => $pestana === $clave,
                    'border-transparent text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white' => $pestana !== $clave,
                ])
            >{{ $datos['titulo'] }} ({{ $datos['total'] }})</button>
        @endforeach
    </nav>

    <div class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:input wire:model.live.debounce.300ms="buscar" type="search" label="Trabajador, documento u orden" />
        <flux:select wire:model.live="convenio" label="Convenio">
            <flux:select.option value="">Todos</flux:select.option>
            @foreach ($convenios as $empresa)
                <flux:select.option :value="$empresa->id">{{ $empresa->razon_social }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="examen" label="Examen">
            <flux:select.option value="">Todos</flux:select.option>
            @foreach ($tiposExamen as $tipo)
                <flux:select.option :value="$tipo->id">{{ $tipo->nombre }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="cita" label="Cita">
            <flux:select.option value="">Todas</flux:select.option>
            <flux:select.option value="sin_cita">Sin cita</flux:select.option>
            <flux:select.option value="ya_paso">Ya pasó</flux:select.option>
            <flux:select.option value="proximas">Próximas</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->examenes">
        <flux:table.columns>
            <flux:table.column>Trabajador</flux:table.column>
            <flux:table.column>Orden</flux:table.column>
            <flux:table.column>Convenio</flux:table.column>
            <flux:table.column>Examen</flux:table.column>
            <flux:table.column>Cita</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->examenes as $fila)
                @php($paciente = $fila->orden->paciente)
                <flux:table.row :key="$fila->id">
                    <flux:table.cell>
                        <div><flux:link :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate class="font-semibold">{{ $paciente->nombre_completo }}</flux:link></div>
                        <span class="tabular-nums">{{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }}</span>
                    </flux:table.cell>
                    <flux:table.cell class="tabular-nums">
                        <span class="block font-semibold">{{ $fila->orden->numero }}</span>{{ $fila->orden->fecha->format('d/m/Y') }}
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-normal">{{ $fila->orden->empresaConvenio?->razon_social ?? 'Independiente' }}</flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        <span class="block">{{ $fila->tipoExamen->nombre }}</span><x-estado-examen :examen="$fila" :con-nombre="false" />
                    </flux:table.cell>
                    <flux:table.cell class="tabular-nums">
                        @if ($fila->cita === null)
                            <span class="font-semibold">{{ $fila->estado === \App\Enums\EstadoExamen::Aplazado ? 'Espera nueva fecha' : 'Sin cita' }}</span>
                        @else
                            @if ($fila->estado === \App\Enums\EstadoExamen::Asignado && $fila->cita->fin->isPast())
                                <span class="block font-semibold text-red-700 dark:text-red-400">Ya pasó</span>
                            @endif
                            {{ $fila->cita->inicio->format('d/m/Y · H:i') }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <div class="flex flex-wrap justify-end gap-2">
                        @if ($fila->sePuedeAgendar())
                            @can('create', \App\Models\Cita::class)
                                <flux:button size="sm" variant="primary" :href="route('pacientes.ordenes.agendar', ['paciente' => $paciente, 'orden' => $fila->orden])" wire:navigate>Agendar</flux:button>
                            @endcan
                            @can('cancelar', \App\Models\Examen::class)
                                <flux:button size="sm" variant="ghost" wire:click="abrirCancelarExamenes({{ $fila->orden_id }}, {{ $fila->id }})">Cancelar examen</flux:button>
                            @endcan
                        @endif
                        @php($examen = $fila)
                        @if ($examen->quedoPendienteEnSuCita())
                            @can('cancelar', \App\Models\Examen::class)
                                <flux:button size="sm" variant="ghost" wire:click="abrirSacarExamen({{ $examen->id }})">Otra fecha o cancelar</flux:button>
                            @endcan
                        @endif
                        @if ($fila->cita && $fila->estado === \App\Enums\EstadoExamen::Asignado)
                            @if ($this->sePuedeAbrir($fila))
                                <flux:button size="sm" variant="primary" wire:click="abrirHistoria({{ $fila->cita_id }}, {{ $fila->id }})" aria-label="Abrir la historia de {{ $fila->tipoExamen->nombre }} de {{ $paciente->nombre_completo }}">Abrir historia</flux:button>
                            @endif
                            @if ($this->sePuedeMarcar($fila->cita))
                                <flux:button size="sm" wire:click="noSePresento({{ $fila->cita_id }})" wire:confirm="¿Marcar que {{ $paciente->nombre_completo }} no se presentó? Vale para todos los exámenes de esa cita.">No se presentó</flux:button>
                            @endif
                            @if ($fila->cita->sePuedeCambiar())
                                @can('update', $fila->cita)
                                    <flux:button size="sm" :href="route('pacientes.ordenes.reprogramar', ['paciente' => $paciente, 'orden' => $fila->orden, 'cita' => $fila->cita])" wire:navigate aria-label="Cambiar la fecha de la cita de {{ $paciente->nombre_completo }}">Cambiar fecha</flux:button>
                                @endcan
                            @endif
                        @endif
                        <x-enlace-historia :examen="$fila" />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">No hay exámenes pendientes aquí.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @include('livewire.agenda.ventana-cancelar-examenes')
    @include('livewire.agenda.ventana-sacar-examen')
</div>
