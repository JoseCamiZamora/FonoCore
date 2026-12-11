<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Empresas</flux:heading>
            <flux:subheading>Regístrelas antes que a sus trabajadores. Solo se muestran las activas.</flux:subheading>
        </div>

        @can('create', \App\Models\Empresa::class)
            <flux:button variant="primary" icon="plus" :href="route($prefijo.'empresas.crear')" wire:navigate>
                Nueva empresa
            </flux:button>
        @endcan
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif

    <div class="flex flex-wrap items-center gap-3">
        @if ($this->puedeVerInactivas())
            <div role="tablist" aria-label="Estado" class="inline-flex gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-700">
                @foreach (['activas' => 'Activas', 'inactivas' => 'Inactivas'] as $valor => $texto)
                    <button
                        type="button"
                        role="tab"
                        aria-selected="{{ $estado === $valor ? 'true' : 'false' }}"
                        wire:click="verEstado('{{ $valor }}')"
                        @class([
                            'min-h-9 rounded-md px-4 text-sm',
                            'bg-white font-semibold shadow-sm dark:bg-zinc-900' => $estado === $valor,
                            'text-zinc-600 dark:text-zinc-300' => $estado !== $valor,
                        ])
                    >{{ $texto }}</button>
                @endforeach
            </div>
        @endif
        <div class="w-full max-w-md">
            <flux:input
                wire:model.live.debounce.300ms="buscar"
                type="search"
                icon="magnifying-glass"
                placeholder="Buscar por razón social o NIT"
                aria-label="Buscar empresa"
            />
        </div>
        <flux:text>
            {{ $this->empresas->total() }} {{ $this->empresas->total() === 1 ? 'empresa' : 'empresas' }} {{ $estado === 'activas' ? ($this->empresas->total() === 1 ? 'activa' : 'activas') : ($this->empresas->total() === 1 ? 'inactiva' : 'inactivas') }}
        </flux:text>
    </div>

    @if ($this->desactivada)
        <flux:callout icon="information-circle" wire:key="aviso-desactivada">
            <flux:callout.heading>«{{ $this->desactivada->razon_social }}» quedó inactiva.</flux:callout.heading>
            <flux:callout.text>Ya no aparece en listados ni buscadores. Lo que ya la usa la sigue mostrando.</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" wire:click="deshacer">Deshacer</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <flux:table :paginate="$this->empresas">
        <flux:table.columns>
            <flux:table.column>Razón social</flux:table.column>
            <flux:table.column>NIT</flux:table.column>
            <flux:table.column>Representante legal</flux:table.column>
            <flux:table.column>Teléfono</flux:table.column>
            <flux:table.column>Dirección</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->empresas as $empresa)
                <flux:table.row :key="$empresa->id">
                    <flux:table.cell variant="strong">{{ $empresa->razon_social }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $empresa->nit }}</flux:table.cell>
                    <flux:table.cell>{{ $empresa->representante_legal }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $empresa->telefono }}</flux:table.cell>
                    <flux:table.cell>{{ $empresa->direccion }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <div class="flex justify-end gap-2">
                            @can('update', $empresa)
                                <flux:button size="sm" :href="route($prefijo.'empresas.editar', $empresa)" wire:navigate>Editar</flux:button>
                            @endcan
                            @can('cambiarEstado', $empresa)
                                @if ($empresa->activo)
                                    <flux:button size="sm" variant="danger" wire:click="desactivar({{ $empresa->id }})">Desactivar</flux:button>
                                @else
                                    <flux:button size="sm" variant="primary" wire:click="reactivar({{ $empresa->id }})">Reactivar</flux:button>
                                @endif
                            @endcan
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="py-10 text-center">
                        Ninguna empresa {{ $estado === 'activas' ? 'activa' : 'inactiva' }} coincide con la búsqueda.
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
