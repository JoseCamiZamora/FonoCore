{{--
    Panel «Mis frases» de un campo (HC-F5-08). Buscar filtra en el navegador; x-on:input.stop evita que escribir en el
    buscador cuente como un cambio de la historia.
--}}
<div
    wire:key="frases-{{ $destino }}"
    x-data="{ busca: '', sinTildes: (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() }"
    class="mt-2 flex flex-col gap-3 rounded-xl border border-zinc-300 bg-zinc-50 p-4 dark:border-zinc-600 dark:bg-zinc-800"
>
    @if ($this->frases->isEmpty())
        <flux:text class="text-sm">Todavía no tiene frases para este campo. Escriba el texto y guárdelo como frase: la próxima vez lo inserta con un clic.</flux:text>
    @else
        <flux:input x-model="busca" x-on:input.stop x-on:change.stop type="search" label="Mis frases para «{{ $etiqueta }}»" placeholder="Buscar una palabra" />
        <ul class="flex max-h-80 flex-col overflow-y-auto">
            @foreach ($this->frases as $frase)
                <li
                    wire:key="frase-{{ $frase->id }}"
                    data-texto="{{ $frase->texto }}"
                    x-show="sinTildes($el.dataset.texto).includes(sinTildes(busca.trim()))"
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-zinc-200 py-2 dark:border-zinc-700"
                >
                    <span class="min-w-0 flex-1 basis-64 text-sm break-words whitespace-pre-line">{{ $frase->texto }}</span>
                    <span class="flex gap-1">
                        <flux:button variant="ghost" x-on:click="$wire.eliminarFrase({{ $frase->id }})" aria-label="Eliminar la frase: {{ $frase->texto }}">Eliminar</flux:button>
                        <flux:button x-on:click="llamar('insertarFrase', {{ $frase->id }})" aria-label="Insertar la frase: {{ $frase->texto }}">Insertar</flux:button>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
        <p role="status" class="min-w-0 flex-1 basis-64 text-sm text-zinc-600 dark:text-zinc-300">{{ $this->avisoFrases ?: 'Solo usted ve sus frases. No escriba nombres ni datos de un paciente.' }}</p>
        <flux:button variant="ghost" x-on:click="$wire.guardarFrase()">Guardar lo escrito como frase</flux:button>
    </div>
</div>
