{{-- Filas dinámicas: una tabla a la que se le agregan y quitan filas. Las vacías no se guardan. --}}
@php($filas = (array) ($respuestas[$campo->clave] ?? []))
<div class="flex flex-col gap-3">
    @if ($filas !== [])
        <div class="overflow-x-auto">
            <table class="w-full min-w-[46rem] text-sm">
                <caption class="sr-only">{{ $campo->etiqueta }}</caption>
                <thead>
                    <tr>
                        @foreach ($campo->columnas as $columna)
                            <th scope="col" class="pe-2 pb-1 text-start font-medium">{{ $columna->etiqueta }}{{ $columna->obligatorio ? ' *' : '' }}</th>
                        @endforeach
                        <th scope="col" class="pb-1 text-start font-medium">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_keys($filas) as $i)
                        <tr wire:key="{{ $campo->clave }}-{{ $i }}-de-{{ count($filas) }}">
                            @foreach ($campo->columnas as $columna)
                                @php($modelo = "respuestas.{$campo->clave}.{$i}.{$columna->clave}")
                                <td class="py-1 pe-2" data-dato="{{ $campo->clave }}.{{ $i }}.{{ $columna->clave }}">
                                    @if ($columna->tipo === \App\Domain\Plantillas\TipoCampo::Opcion)
                                        <flux:select wire:model="{{ $modelo }}" :aria-label="$columna->etiqueta.', fila '.($i + 1)">
                                            <flux:select.option value="">—</flux:select.option>
                                            @foreach ($columna->opciones as $valor => $texto)
                                                <flux:select.option :value="$valor">{{ $texto }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    @else
                                        <flux:input
                                            wire:model="{{ $modelo }}"
                                            :type="match ($columna->tipo) { \App\Domain\Plantillas\TipoCampo::Numero => 'number', \App\Domain\Plantillas\TipoCampo::Fecha => 'date', default => 'text' }"
                                            :maxlength="$columna->tipo === \App\Domain\Plantillas\TipoCampo::Texto ? ($columna->max ?? \App\Domain\Plantillas\ReglasValidacion::MAX_TEXTO) : null"
                                            :aria-label="$columna->etiqueta.', fila '.($i + 1)"
                                        />
                                    @endif
                                </td>
                            @endforeach
                            <td class="py-1">
                                <flux:button variant="ghost" x-on:click="llamar('quitarFila', '{{ $campo->clave }}', {{ $i }})" :aria-label="'Quitar fila '.($i + 1)">Quitar</flux:button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @foreach (collect($errors->getMessages())->filter(fn ($m, $clave) => str_starts_with($clave, "respuestas.{$campo->clave}."))->flatten()->unique() as $mensaje)
            <p role="alert" class="text-sm font-medium text-red-700 dark:text-red-400">{{ $mensaje }}</p>
        @endforeach
    @endif
    @if (count($filas) < $campo->maximoDeFilas())
        <div><flux:button icon="plus" wire:click="agregarFila('{{ $campo->clave }}')">Agregar {{ mb_strtolower($campo->etiqueta) }}</flux:button></div>
    @endif
</div>
