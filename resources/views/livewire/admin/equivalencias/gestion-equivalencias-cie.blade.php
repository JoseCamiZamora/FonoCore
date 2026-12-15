<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Equivalencias CIE-10 → CIE-11</flux:heading>
            <flux:subheading>Propias de FonoCore, no son las tablas de la OMS. Se aprenden cuando la profesional cierra una historia con un par nuevo; al elegir esa CIE-10, se propone la CIE-11. Aquí se corrigen o se agregan.</flux:subheading>
        </div>
        @can('create', \App\Models\EquivalenciaCie::class)
            <flux:button variant="primary" icon="plus" wire:click="nueva">Agregar equivalencia</flux:button>
        @endcan
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif

    <div class="max-w-sm">
        <flux:input wire:model.live.debounce.300ms="buscar" icon="magnifying-glass" placeholder="Buscar por código CIE-10 o CIE-11" aria-label="Buscar por código" />
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <table class="w-full min-w-[48rem] text-sm">
            <thead>
                <tr class="border-b border-zinc-200 text-start dark:border-zinc-700">
                    <th scope="col" class="px-4 py-3 text-start font-medium">CIE-10</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">CIE-11</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">Origen</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium"><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->equivalencias as $equivalencia)
                    <tr wire:key="equivalencia-{{ $equivalencia->id }}" class="border-b border-zinc-100 align-top last:border-0 dark:border-zinc-800">
                        <td class="px-4 py-3"><strong class="tabular-nums">{{ $equivalencia->cie10->codigo }}</strong> · {{ $equivalencia->cie10->nombre }}</td>
                        <td class="px-4 py-3"><strong class="tabular-nums">{{ $equivalencia->cie11->codigo }}</strong> · {{ $equivalencia->cie11->nombre }}</td>
                        <td class="px-4 py-3">
                            {{ $equivalencia->origen === \App\Models\EquivalenciaCie::APRENDIDA ? 'Aprendida' : 'Administrador' }}
                            @if ($equivalencia->usuario)<span class="block text-xs text-zinc-600 dark:text-zinc-300">{{ $equivalencia->usuario->name }}</span>@endif
                            @unless ($equivalencia->activo)<flux:badge size="sm" color="zinc">Inactiva</flux:badge>@endunless
                        </td>
                        <td class="px-4 py-3 text-end">
                            <div class="flex flex-wrap justify-end gap-2">
                                @can('update', $equivalencia)
                                    <flux:button size="sm" wire:click="editar({{ $equivalencia->id }})">Editar</flux:button>
                                @endcan
                                @can('cambiarEstado', $equivalencia)
                                    <flux:button size="sm" variant="ghost" wire:click="cambiarEstado({{ $equivalencia->id }}, {{ $equivalencia->activo ? 'false' : 'true' }})">{{ $equivalencia->activo ? 'Desactivar' : 'Reactivar' }}</flux:button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-zinc-600 dark:text-zinc-300">Todavía no hay equivalencias. Se crean solas cuando la profesional cierra historias con diagnósticos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $this->equivalencias->links() }}

    <flux:modal wire:model="mostrarFormulario" class="w-full max-w-2xl">
        <form wire:submit="guardar" class="flex flex-col gap-5">
            <flux:heading size="lg">{{ $editandoId ? 'Editar equivalencia' : 'Agregar equivalencia' }}</flux:heading>
            @foreach (['cie10' => ['CIE-10', $cie10, $resultados10, 'buscarCie10'], 'cie11' => ['CIE-11', $cie11, $resultados11, 'buscarCie11']] as $catalogo => [$etiqueta, $elegido, $resultados, $modelo])
                <div wire:key="equivalencia-{{ $catalogo }}" class="flex flex-col gap-2">
                    <span class="text-sm font-medium">{{ $etiqueta }} *</span>
                    @if ($elegido)
                        <div class="rounded-lg border border-accent bg-accent/10 px-3 py-2 text-sm"><strong class="tabular-nums">{{ $elegido->codigo }}</strong> · {{ $elegido->nombre }}</div>
                    @endif
                    <flux:input wire:model.live.debounce.300ms="{{ $modelo }}" icon="magnifying-glass" :aria-label="'Buscar '.$etiqueta" :placeholder="$elegido ? 'Buscar otro código' : 'Código o palabra'" autocomplete="off" />
                    @if ($resultados->isNotEmpty())
                        <ul role="list" class="flex max-h-56 flex-col overflow-y-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                            @foreach ($resultados as $codigo)
                                <li wire:key="eq-{{ $catalogo }}-{{ $codigo->id }}" class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                                    <button type="button" wire:click="elegir('{{ $catalogo }}', {{ $codigo->id }})" class="flex min-h-11 w-full gap-3 px-3 py-2 text-start text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                        <strong class="w-16 shrink-0 tabular-nums">{{ $codigo->codigo }}</strong><span>{{ $codigo->nombre }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <flux:error name="{{ $catalogo }}_id" />
                </div>
            @endforeach
            <div class="flex justify-end gap-3">
                <flux:modal.close><flux:button>Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
