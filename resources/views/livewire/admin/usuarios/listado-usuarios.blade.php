<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Usuarios</flux:heading>
            <flux:subheading>Quién entra al sistema y con qué roles. No se borran: se desactivan.</flux:subheading>
        </div>
        @can('create', \App\Models\User::class)
            <flux:button variant="primary" icon="plus" :href="route('admin.usuarios.crear')" wire:navigate>Nuevo usuario</flux:button>
        @endcan
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif
    @error('estado')
        <flux:callout variant="danger" icon="x-circle" :heading="$message" />
    @enderror

    <div class="flex flex-wrap items-center justify-between gap-3">
        @if ($this->puedeVerInactivos())
            <div role="tablist" aria-label="Estado" class="inline-flex gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-700">
                @foreach (['activos' => 'Activos', 'inactivos' => 'Inactivos'] as $valor => $texto)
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
                    >{{ $texto }} ({{ $this->conteos[$valor] }})</button>
                @endforeach
            </div>
        @endif
        <div class="w-full max-w-sm">
            <flux:input wire:model.live.debounce.300ms="buscar" type="search" icon="magnifying-glass" placeholder="Buscar por nombre o correo" aria-label="Buscar usuario" />
        </div>
    </div>

    <flux:table :paginate="$this->usuarios">
        <flux:table.columns>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Correo</flux:table.column>
            <flux:table.column>Roles</flux:table.column>
            <flux:table.column align="end">Acciones</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->usuarios as $usuario)
                <flux:table.row :key="$usuario->id">
                    <flux:table.cell variant="strong">
                        {{ $usuario->name }}
                        @if ($usuario->email_verified_at === null)
                            <flux:badge size="sm" color="amber" class="ms-2">Sin contraseña</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $usuario->email }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach ($usuario->getRoleNames() as $rol)
                                <flux:badge size="sm" color="teal">{{ \App\Support\Usuarios\DatosUsuario::etiquetaDeRol($rol) }}</flux:badge>
                            @endforeach
                            @if ($usuario->empresa)
                                <span class="text-xs text-zinc-600 dark:text-zinc-300">· {{ $usuario->empresa->razon_social }}</span>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <div class="flex justify-end gap-2">
                            @can('update', $usuario)
                                @if ($usuario->activo && $usuario->email_verified_at === null)
                                    <flux:button size="sm" wire:click="reenviarEnlace({{ $usuario->id }})">Reenviar enlace</flux:button>
                                @endif
                                <flux:button size="sm" :href="route('admin.usuarios.editar', $usuario)" wire:navigate>Editar</flux:button>
                            @endcan
                            @can('cambiarEstado', $usuario)
                                @if ($usuario->activo)
                                    @unless ($usuario->is(auth()->user()))
                                        <flux:button size="sm" variant="danger" wire:click="cambiarEstado({{ $usuario->id }}, false)">Desactivar</flux:button>
                                    @endunless
                                @else
                                    <flux:button size="sm" variant="primary" wire:click="cambiarEstado({{ $usuario->id }}, true)">Reactivar</flux:button>
                                @endif
                            @endcan
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-10 text-center">No hay usuarios {{ $estado }} que coincidan con la búsqueda.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:text>Nadie puede desactivarse a sí mismo, y siempre debe quedar al menos un Super admin activo.</flux:text>
</div>
