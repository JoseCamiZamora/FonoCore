{{--
    Un campo de la plantilla (App\Domain\Plantillas\Campo). Los condicionales se muestran en el navegador, sin ir al
    servidor; si no aplican, no se exigen ni se guardan al cerrar.
--}}
@php
    $modelo = "respuestas.{$campo->clave}";
    $etiqueta = $campo->etiqueta.($campo->obligatorio ? ' *' : '');
    $ancho = in_array($campo->tipo, [\App\Domain\Plantillas\TipoCampo::TextoLargo, \App\Domain\Plantillas\TipoCampo::Filas, \App\Domain\Plantillas\TipoCampo::Casillas], true) ? 'sm:col-span-2' : '';
    $porConfirmarla = in_array($campo->clave, $porConfirmarVigentes, true);
@endphp
<div
    wire:key="campo-{{ $campo->clave }}"
    data-dato="{{ $campo->clave }}"
    class="min-w-0 {{ $ancho }}"
    @if ($campo->si) x-show="aplica(@js($campo->si['campo']), @js($campo->si['valor']))" @unless ($campo->aplica($respuestas)) x-cloak @endunless @endif
>
    @switch($campo->tipo)
        @case(\App\Domain\Plantillas\TipoCampo::Opcion)
            @if ($campo->sugerencia)
                @include('livewire.examen.campo-sugerido')
            @elseif ($campo->enBotones)
                <fieldset class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                    <legend class="sr-only">{{ $etiqueta }}</legend>
                    <span class="flex flex-col text-sm">
                        <span aria-hidden="true">{{ $campo->etiqueta }}</span>
                        @if ($porConfirmarla)
                            <span class="text-xs font-semibold text-amber-800 dark:text-amber-300">Por confirmar</span>
                        @endif
                    </span>
                    <span class="flex gap-1.5">
                        @foreach ($campo->opciones as $valor => $texto)
                            <label @class([
                                'flex min-h-11 cursor-pointer items-center rounded-lg border border-zinc-300 px-3.5 text-sm font-semibold text-zinc-600 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent dark:border-zinc-600 dark:text-zinc-300',
                                'has-[:checked]:!border-amber-700 has-[:checked]:!bg-amber-50 has-[:checked]:!text-amber-900 dark:has-[:checked]:!bg-amber-950 dark:has-[:checked]:!text-amber-200' => $valor === 'positivo',
                                'has-[:checked]:border-accent has-[:checked]:bg-accent/10 has-[:checked]:text-accent-content' => ! $porConfirmarla,
                                'has-[:checked]:border-dashed has-[:checked]:border-amber-700 has-[:checked]:bg-amber-50 has-[:checked]:text-amber-900 dark:has-[:checked]:border-amber-400 dark:has-[:checked]:bg-amber-950 dark:has-[:checked]:text-amber-200' => $porConfirmarla,
                            ])>
                                <input type="radio" wire:model="{{ $modelo }}" name="{{ $campo->clave }}" value="{{ $valor }}" @if ($porConfirmarla) x-on:click="confirmar('{{ $campo->clave }}')" @endif class="sr-only" />
                                {{ $texto }}
                            </label>
                        @endforeach
                    </span>
                </fieldset>
            @else
                <flux:select wire:model="{{ $modelo }}" :label="$etiqueta">
                    <flux:select.option value="">Elija una opción</flux:select.option>
                    @foreach ($campo->opciones as $valor => $texto)
                        <flux:select.option :value="$valor">{{ $texto }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @break

        @case(\App\Domain\Plantillas\TipoCampo::Casillas)
            <fieldset>
                <legend class="text-sm font-medium">{{ $etiqueta }}</legend>
                <div class="flex flex-wrap gap-x-7">
                    @foreach ($campo->opciones as $valor => $texto)
                        <label class="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm">
                            <input type="checkbox" wire:model="{{ $modelo }}" value="{{ $valor }}" class="size-5 accent-[var(--color-accent)]" />
                            {{ $texto }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @break

        @case(\App\Domain\Plantillas\TipoCampo::TextoLargo)
            <flux:field>
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                    <flux:label>{{ $etiqueta }}</flux:label>
                    <flux:button size="sm" variant="ghost" x-on:click="$wire.alternarFrases('{{ $campo->clave }}')" aria-expanded="{{ $this->frasesEn === $campo->clave ? 'true' : 'false' }}" aria-label="Mis frases para {{ $campo->etiqueta }}">{{ $this->frasesEn === $campo->clave ? 'Cerrar mis frases' : 'Mis frases' }}</flux:button>
                </div>
                <flux:textarea wire:model="{{ $modelo }}" rows="2" :maxlength="$campo->max ?? \App\Domain\Plantillas\ReglasValidacion::MAX_TEXTO_LARGO" />
                <flux:error name="{{ $modelo }}" />
            </flux:field>
            @if ($this->frasesEn === $campo->clave)
                @include('livewire.examen.frases', ['destino' => $campo->clave, 'etiqueta' => $campo->etiqueta])
            @endif
            @break

        @case(\App\Domain\Plantillas\TipoCampo::Filas)
            @include('livewire.examen.campo-filas')
            @break

        @default
            <flux:input
                wire:model="{{ $modelo }}"
                :label="$etiqueta"
                :type="match ($campo->tipo) { \App\Domain\Plantillas\TipoCampo::Numero => 'number', \App\Domain\Plantillas\TipoCampo::Fecha => 'date', default => 'text' }"
                :min="$campo->min"
                :max="$campo->tipo === \App\Domain\Plantillas\TipoCampo::Fecha ? now()->format('Y-m-d') : ($campo->tipo === \App\Domain\Plantillas\TipoCampo::Numero ? $campo->max : null)"
                :step="$campo->tipo === \App\Domain\Plantillas\TipoCampo::Numero ? ($campo->paso ?? 'any') : null"
                :maxlength="$campo->tipo === \App\Domain\Plantillas\TipoCampo::Texto ? ($campo->max ?? \App\Domain\Plantillas\ReglasValidacion::MAX_TEXTO) : null"
            />
    @endswitch

    @if ($porConfirmarla && ! $campo->enBotones)
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <span class="text-sm font-semibold text-amber-800 dark:text-amber-300">Por confirmar</span>
            <flux:button size="sm" x-on:click="llamar('confirmar', '{{ $campo->clave }}')" x-bind:disabled="guardando" aria-label="Confirmar {{ $campo->etiqueta }}">Confirmar</flux:button>
        </div>
    @endif
    @if ($campo->ayuda)
        <flux:text class="mt-1 text-sm">{{ $campo->ayuda }}</flux:text>
    @endif
    @if ($campo->enBotones || $campo->sugerencia || $campo->tipo === \App\Domain\Plantillas\TipoCampo::Casillas)
        <flux:error :name="$modelo" />
    @endif
</div>
