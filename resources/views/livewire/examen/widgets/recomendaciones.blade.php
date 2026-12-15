{{-- Recomendaciones del catálogo del tipo de examen (HC-F3-04). No son obligatorias; las que tienen en_certificado salen en el certificado de la empresa. --}}
@if ($editable)
    <fieldset class="flex flex-col gap-2">
        <legend class="mb-1 text-sm">Marque las que apliquen. Salen en el certificado de la empresa, salvo las que dicen «Solo en la historia».</legend>
        @if ($this->recomendacionesDisponibles->isEmpty())
            <flux:text class="text-sm">No hay recomendaciones para este examen. Pídale al administrador que las registre en Configuración › Catálogos › Recomendaciones.</flux:text>
        @endif
        <div class="grid gap-x-6 sm:grid-cols-2">
            @foreach ($this->recomendacionesDisponibles as $recomendacion)
                <label wire:key="recomendacion-{{ $recomendacion->id }}" class="flex min-h-11 cursor-pointer items-start gap-2.5 py-2 text-sm">
                    <input type="checkbox" wire:model="recomendacionesElegidas" value="{{ $recomendacion->id }}" class="mt-0.5 size-5 shrink-0 accent-[var(--color-accent)]" />
                    <span>{{ $recomendacion->nombre }}@unless ($recomendacion->activo) <span class="text-zinc-600 dark:text-zinc-300">(inactiva)</span>@endunless @unless ($recomendacion->en_certificado) <span class="block text-xs text-zinc-600 dark:text-zinc-300">Solo en la historia</span>@endunless</span>
                </label>
            @endforeach
        </div>
        <flux:error name="recomendaciones" />
    </fieldset>
@else
    @php($marcadas = ($examen ?? $this->examen)->recomendaciones()->get())
    @if ($marcadas->isEmpty())
        <flux:text class="text-sm">Sin recomendaciones marcadas.</flux:text>
    @else
        <ul class="list-disc ps-5 text-sm">
            @foreach ($marcadas as $fila)
                <li wire:key="recomendacion-lectura-{{ $fila->id }}">{{ $fila->nombre }}</li>
            @endforeach
        </ul>
    @endif
@endif
