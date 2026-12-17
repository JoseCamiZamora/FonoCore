<div class="flex flex-col gap-2">
    <flux:label>{{ $etiqueta }}@if ($obligatorio) <span aria-hidden="true">&nbsp;*</span>@endif</flux:label>

    @if ($this->seleccionada)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-accent/40 bg-accent/5 px-4 py-2">
            <div class="text-sm">
                <span class="font-semibold">{{ $this->seleccionada['texto'] }}</span>
                @if ($this->seleccionada['detalle'] !== '')
                    <span class="text-zinc-600 dark:text-zinc-300">· {{ $this->seleccionada['detalle'] }}</span>
                @endif
                @unless ($this->seleccionada['activo'])
                    <flux:badge size="sm" color="zinc" class="ms-2">Inactivo</flux:badge>
                @endunless
            </div>
            <flux:button size="sm" wire:click="quitar">Cambiar</flux:button>
        </div>
    @else
        <flux:input
            wire:model.live.debounce.300ms="buscar"
            type="search"
            icon="magnifying-glass"
            :placeholder="$marcador"
            :aria-label="'Buscar '.mb_strtolower($etiqueta)"
            autocomplete="off"
        />

        @if (mb_strlen(trim($buscar)) >= 2)
            @if ($this->resultados->isEmpty())
                <flux:text>No hay resultados para «{{ $buscar }}».</flux:text>
            @else
                <ul class="max-h-64 divide-y divide-zinc-200 overflow-y-auto rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" role="list">
                    @foreach ($this->resultados as $indice => $opcion)
                        <li wire:key="opcion-{{ $indice }}-{{ $opcion['id'] }}">
                            <button
                                type="button"
                                wire:click="elegir({{ $opcion['id'] }})"
                                class="flex min-h-11 w-full flex-col items-start justify-center px-4 py-2 text-start text-sm hover:bg-zinc-50 focus-visible:bg-zinc-50 dark:hover:bg-zinc-700/50"
                            >
                                <span class="font-medium">{{ $opcion['texto'] }}</span>
                                @if ($opcion['detalle'] !== '')
                                    <span class="text-xs text-zinc-600 dark:text-zinc-300">{{ $opcion['detalle'] }}</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    @endif
</div>
