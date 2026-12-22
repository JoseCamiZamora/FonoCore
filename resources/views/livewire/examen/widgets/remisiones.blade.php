{{-- Remisiones del catálogo del tipo de examen, cada una con su motivo (HC-F4-01). El motivo no sale en el certificado de la empresa. --}}
@if ($editable)
    <fieldset class="flex flex-col">
        <legend class="mb-2 text-sm">Marque a quién remite y escriba el motivo de cada una. El certificado de la empresa muestra a quién se remite, nunca el motivo.</legend>
        @if ($this->remisionesDisponibles->isEmpty())
            <flux:text class="text-sm">No hay remisiones para este examen. Pídale al administrador que las registre en Configuración › Catálogos › Remisiones.</flux:text>
        @endif
        @foreach ($this->remisionesDisponibles as $remision)
            <div wire:key="remision-{{ $remision->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-zinc-200 py-1.5 dark:border-zinc-700">
                <label class="flex min-h-11 flex-1 basis-56 cursor-pointer items-center gap-2.5 text-sm">
                    <input type="checkbox" wire:model="remisiones.{{ $remision->id }}.marcada" class="size-5 shrink-0 accent-[var(--color-accent)]" />
                    <span>{{ $remision->nombre }}@unless ($remision->activo) <span class="text-zinc-600 dark:text-zinc-300">(inactiva)</span>@endunless</span>
                </label>
                <div class="flex min-w-0 flex-[2] basis-80 flex-col gap-2 py-1" x-show="$wire.remisiones[{{ $remision->id }}]?.marcada" @unless ($this->remisiones[$remision->id]['marcada'] ?? false) x-cloak @endunless>
                    @if ($remision->pide_destino)
                        <flux:input data-dato="remisiones.{{ $remision->id }}.destino" wire:model="remisiones.{{ $remision->id }}.destino" aria-label="A quién remite" placeholder="A quién remite (sale en el certificado)" maxlength="{{ \App\Support\Examenes\RemisionesHistoria::MAX_DESTINO }}" />
                        <flux:error name="remisiones.{{ $remision->id }}.destino" />
                    @endif
                    <flux:input data-dato="remisiones.{{ $remision->id }}" wire:model="remisiones.{{ $remision->id }}.motivo" aria-label="Motivo de la remisión a {{ $remision->nombre }}" placeholder="Motivo (obligatorio para cerrar)" maxlength="{{ \App\Support\Examenes\RemisionesHistoria::MAX_MOTIVO }}" />
                    @php($destinoFrases = "remision:{$remision->id}")
                    <div><flux:button size="sm" variant="ghost" x-on:click="$wire.alternarFrases('{{ $destinoFrases }}')" aria-expanded="{{ $this->frasesEn === $destinoFrases ? 'true' : 'false' }}" aria-label="Mis frases para el motivo de {{ $remision->nombre }}">{{ $this->frasesEn === $destinoFrases ? 'Cerrar mis frases' : 'Mis frases' }}</flux:button></div>
                    @if ($this->frasesEn === $destinoFrases)
                        @include('livewire.examen.frases', ['destino' => $destinoFrases, 'etiqueta' => 'Motivo de la remisión'])
                    @endif
                </div>
                <div class="w-full"><flux:error name="remisiones.{{ $remision->id }}" /></div>
            </div>
        @endforeach
        <flux:error name="remisiones" />
    </fieldset>
@else
    @php($marcadas = ($examen ?? $this->examen)->remisiones()->get())
    @if ($marcadas->isEmpty())
        <flux:text class="text-sm">Sin remisiones.</flux:text>
    @else
        <ul class="list-disc ps-5 text-sm">
            @foreach ($marcadas as $fila)
                <li wire:key="remision-lectura-{{ $fila->id }}"><span class="font-medium">{{ $fila->aQuien() }}:</span> {{ $fila->motivo ?? 'falta el motivo' }}</li>
            @endforeach
        </ul>
    @endif
@endif
