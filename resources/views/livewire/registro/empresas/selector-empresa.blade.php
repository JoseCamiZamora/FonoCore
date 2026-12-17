<div class="flex flex-col gap-2">
    <flux:label>{{ $etiqueta }}@if ($obligatorio) <span aria-hidden="true">&nbsp;*</span>@endif</flux:label>

    @if ($this->seleccionada)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-accent/40 bg-accent/5 px-4 py-3">
            <div class="text-sm">
                <span class="font-semibold">{{ $this->seleccionada->razon_social }}</span>
                <span class="text-zinc-600 dark:text-zinc-300">· NIT {{ $this->seleccionada->nit }}</span>
                @unless ($this->seleccionada->activo)
                    <flux:badge size="sm" color="zinc" class="ms-2">Inactiva</flux:badge>
                @endunless
            </div>
            <flux:button size="sm" wire:click="quitar">Cambiar</flux:button>
        </div>
    @else
        <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-64 flex-1">
                <flux:input
                    wire:model.live.debounce.300ms="buscar"
                    type="search"
                    icon="magnifying-glass"
                    placeholder="Buscar por razón social o NIT"
                    :aria-label="'Buscar '.mb_strtolower($etiqueta)"
                />
            </div>
            @can('create', \App\Models\Empresa::class)
                <flux:button icon="plus" wire:click="abrirCrear">Crear empresa</flux:button>
            @endcan
        </div>

        @if (mb_strlen(trim($buscar)) >= 2)
            @if ($this->resultados->isEmpty())
                <flux:text>No hay empresas activas que coincidan con «{{ $buscar }}».</flux:text>
            @else
                <ul class="divide-y divide-zinc-200 overflow-hidden rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" role="list">
                    @foreach ($this->resultados as $empresa)
                        <li wire:key="resultado-{{ $empresa->id }}">
                            <button
                                type="button"
                                wire:click="elegir({{ $empresa->id }})"
                                class="flex min-h-11 w-full items-center justify-between gap-3 px-4 py-2 text-start text-sm hover:bg-zinc-50 focus-visible:bg-zinc-50 dark:hover:bg-zinc-700/50"
                            >
                                <span class="font-medium">{{ $empresa->razon_social }}</span>
                                <span class="tabular-nums text-zinc-600 dark:text-zinc-300">NIT {{ $empresa->nit }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    @endif

    {{-- La ventana se dibuja al final de <body> (@teleport), fuera del formulario del paciente o de la orden donde vive
         el selector: un <form> dentro de otro hace que el navegador cierre el de afuera antes de su botón de guardar,
         y los campos obligatorios de esta ventana, escondidos, bloquearían el envío del formulario de afuera. --}}
    @teleport('body')
        <div>
            <flux:modal wire:model="mostrarCrear" class="w-full max-w-xl">
                <form wire:submit="crear" class="flex flex-col gap-6">
                    <flux:heading size="lg">Crear empresa</flux:heading>

                    @include('livewire.registro.empresas.campos-empresa')

                    <div class="flex justify-end gap-3">
                        <flux:modal.close>
                            <flux:button>Cancelar</flux:button>
                        </flux:modal.close>
                        <flux:button type="submit" variant="primary">Crear y seleccionar</flux:button>
                    </div>
                </form>
            </flux:modal>
        </div>
    @endteleport
</div>
