{{-- Campo de opción con sugerencia del sistema (CLAUDE.md, regla 7): las opciones como tarjetas, con la sugerida marcada. --}}
@php($sugerida = $sugerencias[$campo->sugerencia->value] ?? ['valor' => null, 'detalle' => ''])
<fieldset class="flex flex-col gap-2">
    <legend class="mb-1 text-sm font-medium">{{ $etiqueta }}</legend>
    @foreach ($campo->opciones as $valor => $texto)
        <label class="flex min-h-12 cursor-pointer flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg border-2 border-zinc-200 px-3.5 py-2 text-sm has-[:checked]:border-accent has-[:checked]:bg-accent/10 has-[:checked]:font-semibold has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent dark:border-zinc-700">
            <span class="flex items-center gap-2.5">
                <input type="radio" wire:model.live="{{ $modelo }}" name="{{ $campo->clave }}" value="{{ $valor }}" class="size-4 accent-[var(--color-accent)]" />
                {{ $texto }}
            </span>
            @if ($sugerida['valor'] === $valor)
                <flux:badge size="sm" color="teal">Sugerido</flux:badge>
            @endif
        </label>
    @endforeach
    <flux:text class="text-sm">{{ $sugerida['valor'] === null ? $sugerida['detalle'] : 'Por qué: '.$sugerida['detalle'] }}</flux:text>
</fieldset>
