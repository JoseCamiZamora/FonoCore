<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Catálogos</flux:heading>
        <flux:subheading>Las listas que aparecen en los formularios. Lo desactivado sale de los selectores, pero sigue visible donde ya se usó.</flux:subheading>
    </div>

    <div class="flex flex-wrap items-start gap-6">
        <nav aria-label="Catálogos" class="flex w-full max-w-64 flex-col gap-1">
            @foreach (['Internos · editables' => $internos, 'Oficiales · solo activar' => $oficiales] as $grupo => $lista)
                <div @class(['px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-300', 'pt-4' => ! $loop->first])>{{ $grupo }}</div>
                @foreach ($lista as $opcion)
                    <button
                        type="button"
                        wire:click="elegir('{{ $opcion->value }}')"
                        wire:key="catalogo-{{ $opcion->value }}"
                        @if ($actual === $opcion) aria-current="page" @endif
                        @class([
                            'min-h-10 rounded-lg px-3 text-start text-sm',
                            'bg-accent/10 font-semibold text-accent-content' => $actual === $opcion,
                            'hover:bg-zinc-100 dark:hover:bg-zinc-800' => $actual !== $opcion,
                        ])
                    >{{ $opcion->nombre() }}</button>
                @endforeach
            @endforeach
        </nav>

        <div class="flex min-w-0 flex-1 basis-96 flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <flux:heading size="lg">{{ $actual->nombre() }}</flux:heading>
                    <flux:text>{{ $actual->esOficial() ? 'Oficial · '.$this->fuente : 'Lista interna de FonoCore' }}</flux:text>
                </div>
                @if (! $actual->esOficial())
                    @can('create', $actual->modelo())
                        <flux:button variant="primary" icon="plus" wire:click="nueva">Nueva opción</flux:button>
                    @endcan
                @endif
            </div>

            @if (session('estado'))
                <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
            @endif

            <div class="flex flex-wrap items-center gap-4">
                <div class="w-full max-w-sm">
                    <flux:input wire:model.live.debounce.300ms="buscar" type="search" icon="magnifying-glass" placeholder="Buscar por código o nombre" aria-label="Buscar en el catálogo" />
                </div>
                <flux:checkbox wire:model.live="inactivos" label="Mostrar inactivos" />
            </div>

            <flux:table :paginate="$this->opciones">
                <flux:table.columns>
                    <flux:table.column>Código</flux:table.column>
                    <flux:table.column>Nombre</flux:table.column>
                    <flux:table.column>Estado</flux:table.column>
                    <flux:table.column align="end">Acciones</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->opciones as $fila)
                        <flux:table.row :key="$fila->id">
                            <flux:table.cell class="tabular-nums">{{ $fila->codigo }}</flux:table.cell>
                            <flux:table.cell variant="strong" class="whitespace-normal">{{ $fila->nombre }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$fila->activo ? 'teal' : 'zinc'">{{ $fila->activo ? 'Activo' : 'Inactivo' }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <div class="flex justify-end gap-2">
                                    @can('update', $fila)
                                        <flux:button size="sm" wire:click="editar({{ $fila->id }})">Editar</flux:button>
                                    @endcan
                                    @can('cambiarEstado', $fila)
                                        @if ($fila->activo)
                                            <flux:button size="sm" variant="danger" wire:click="cambiarEstado({{ $fila->id }}, false)">Desactivar</flux:button>
                                        @else
                                            <flux:button size="sm" wire:click="cambiarEstado({{ $fila->id }}, true)">Reactivar</flux:button>
                                        @endif
                                    @endcan
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4" class="py-10 text-center">No hay opciones que coincidan.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>

            @if ($actual->esOficial())
                <flux:text>Los catálogos oficiales no se editan a mano: se actualizan con la versión nueva de la fuente (comando catalogos:importar).</flux:text>
            @endif
        </div>
    </div>

    <flux:modal wire:model="mostrarFormulario" class="w-full max-w-lg">
        <form wire:submit="guardar" class="flex flex-col gap-5">
            <flux:heading size="lg">{{ $editandoId ? 'Editar opción' : 'Nueva opción' }} · {{ $actual->nombre() }}</flux:heading>

            <flux:input
                wire:model="codigo"
                label="Código"
                maxlength="50"
                :disabled="$editandoId !== null"
                :description:trailing="$editandoId ? 'El código no cambia después de crearlo.' : 'Minúsculas, números y guion bajo. No se puede cambiar después.'"
            />
            <flux:input wire:model="nombre" label="Nombre" required maxlength="150" />
            <flux:input wire:model="orden" label="Orden en las listas" type="number" min="0" required />
            @foreach ($actual->camposExtra() as $campo => $etiqueta)
                @php($opcionesExtra = $actual->opcionesExtra($campo))
                @if ($opcionesExtra === null)
                    <flux:input wire:model="extras.{{ $campo }}" :label="$etiqueta" required maxlength="100" wire:key="extra-{{ $campo }}" />
                @else
                    <flux:select wire:model="extras.{{ $campo }}" :label="$etiqueta" required wire:key="extra-{{ $campo }}">
                        <flux:select.option value="">Elija una opción</flux:select.option>
                        @foreach ($opcionesExtra as $id => $nombreOpcion)
                            <flux:select.option :value="$id">{{ $nombreOpcion }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            @endforeach

            <div class="flex justify-end gap-3">
                <flux:modal.close>
                    <flux:button>Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
