<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Equipos</flux:heading>
            <flux:subheading>Audiómetros y su calibración. La profesional elige uno en cada audiometría; si la calibración está vencida, se le avisa y queda anotado en la historia.</flux:subheading>
        </div>
        @can('create', \App\Models\Equipo::class)
            <flux:button variant="primary" icon="plus" wire:click="nuevo">Agregar equipo</flux:button>
        @endcan
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif

    <div class="flex flex-wrap items-start gap-6">
        <div class="min-w-0 flex-1 basis-80 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <ul role="list" class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->equipos as $equipo)
                    <li wire:key="equipo-{{ $equipo->id }}">
                        <button
                            type="button"
                            wire:click="elegir({{ $equipo->id }})"
                            @class(['flex min-h-14 w-full items-center justify-between gap-3 px-4 py-3 text-start', 'bg-accent/5' => $equipoId === $equipo->id])
                        >
                            <span class="flex flex-col">
                                <span class="text-sm font-semibold">{{ $equipo->nombre }}</span>
                                <span class="text-sm text-zinc-600 dark:text-zinc-300">Serie {{ $equipo->serie }} · vence el {{ $equipo->vence_en->format('d/m/Y') }}</span>
                            </span>
                            @if (! $equipo->activo)
                                <flux:badge size="sm" color="zinc">Inactivo</flux:badge>
                            @elseif ($equipo->calibracionVencida())
                                <flux:badge size="sm" color="amber">Calibración vencida</flux:badge>
                            @else
                                <flux:badge size="sm" color="teal">Vigente</flux:badge>
                            @endif
                        </button>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-zinc-600 dark:text-zinc-300">Todavía no hay equipos. Agregue el primero.</li>
                @endforelse
            </ul>
        </div>

        <div class="min-w-0 flex-1 basis-96">
            @if ($seleccionado || $creando)
                <form wire:submit="guardar" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading size="lg">{{ $seleccionado ? $seleccionado->descripcion() : 'Equipo nuevo' }}</flux:heading>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="nombre" label="Nombre" required maxlength="100" placeholder="Por ejemplo, Audiómetro consultorio 1" />
                        <flux:input wire:model="serie" label="Serie" required maxlength="60" />
                        <flux:input wire:model="calibrado_en" type="date" label="Fecha de calibración" required :max="now()->format('Y-m-d')" />
                        <flux:input wire:model="vence_en" type="date" label="Vence el" required />
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-5 dark:border-zinc-700">
                        <div>
                            @if ($seleccionado)
                                @can('cambiarEstado', $seleccionado)
                                    @if ($seleccionado->activo)
                                        <flux:button variant="danger" wire:click="cambiarEstado(false)">Desactivar equipo</flux:button>
                                    @else
                                        <flux:button wire:click="cambiarEstado(true)">Reactivar equipo</flux:button>
                                    @endif
                                @endcan
                            @endif
                        </div>
                        <flux:button type="submit" variant="primary">Guardar</flux:button>
                    </div>
                </form>
            @else
                <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center text-sm text-zinc-600 dark:border-zinc-600 dark:text-zinc-300">
                    Elija un equipo de la lista o agregue uno.
                </div>
            @endif
        </div>
    </div>
</div>
