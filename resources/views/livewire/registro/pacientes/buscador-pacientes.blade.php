{{-- Buscador de pacientes de la barra superior (decisión del 21 dic 2026). «/» lo enfoca; Escape lo cierra. --}}
<div
    class="relative w-full max-w-2xl"
    x-data="{ abierto: false }"
    x-on:click.outside="abierto = false"
    x-on:keydown.escape="abierto = false; $refs.campo.blur()"
    x-on:keydown.window="if ($event.key === '/' && ! ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName) && ! $event.target.isContentEditable) { $event.preventDefault(); $refs.campo.focus() }"
>
    <form wire:submit="abrirPrimero" role="search">
        <label for="buscador-pacientes" class="sr-only">Buscar paciente por nombre o documento</label>
        <div class="relative">
            <flux:icon.magnifying-glass variant="micro" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-zinc-500 dark:text-zinc-400" />
            <input
                id="buscador-pacientes"
                x-ref="campo"
                wire:model.live.debounce.300ms="texto"
                x-on:focus="abierto = true"
                x-on:input="abierto = true"
                type="search"
                autocomplete="off"
                placeholder="Buscar paciente por nombre o cédula"
                aria-controls="resultados-buscador-pacientes"
                aria-keyshortcuts="/"
                class="h-10 w-full rounded-lg border border-zinc-300 bg-white ps-9 pe-10 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white dark:placeholder:text-zinc-400"
            >
            <kbd aria-hidden="true" class="pointer-events-none absolute end-2.5 top-1/2 hidden -translate-y-1/2 rounded border border-zinc-300 px-1.5 text-xs text-zinc-500 sm:block dark:border-zinc-600 dark:text-zinc-400">/</kbd>
        </div>
    </form>

    @if ($this->suficiente())
        <div
            id="resultados-buscador-pacientes"
            x-show="abierto"
            x-cloak
            class="absolute inset-x-0 top-12 z-40 overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
        >
            @if ($this->resultados->isEmpty())
                <p class="px-4 py-3 text-sm text-zinc-600 dark:text-zinc-300" role="status">No hay pacientes con «{{ trim($texto) }}».</p>
            @else
                <p class="border-b border-zinc-100 px-4 py-2 text-xs text-zinc-600 dark:border-zinc-800 dark:text-zinc-300" role="status">
                    {{ $this->resultados->count() === 1 ? '1 paciente' : $this->resultados->count().' pacientes' }} · Enter abre el primero
                </p>
                <ul aria-label="Pacientes encontrados">
                    @foreach ($this->resultados as $paciente)
                        <li wire:key="buscador-{{ $paciente->id }}">
                            <a
                                href="{{ route('pacientes.editar', $paciente) }}"
                                wire:navigate
                                class="flex items-center gap-3 px-4 py-2.5 hover:bg-zinc-50 focus:bg-zinc-50 focus:outline-none dark:hover:bg-zinc-800 dark:focus:bg-zinc-800"
                            >
                                @if ($paciente->foto_ruta)
                                    <img src="{{ route('archivos.paciente.foto', $paciente) }}" alt="" loading="lazy" class="size-11 shrink-0 rounded-full object-cover">
                                @else
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200" aria-hidden="true">
                                        <flux:icon.user variant="mini" />
                                    </span>
                                @endif
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-semibold text-zinc-900 dark:text-white">{{ $paciente->nombre_completo }}</span>
                                    <span class="block truncate text-sm text-zinc-600 dark:text-zinc-300">
                                        {{ $paciente->tipoDocumento?->codigo }} {{ $paciente->numero_documento }}
                                        @if ($paciente->edad() !== null) · {{ $paciente->edad() }} años @endif
                                        · @if (! $paciente->registro_completo) Registro incompleto @elseif ($paciente->es_independiente) Independiente @else {{ $paciente->empresa?->razon_social }} @endif
                                    </span>
                                </span>
                                <span class="hidden shrink-0 text-end text-xs text-zinc-600 sm:block dark:text-zinc-300">
                                    @if ($paciente->ultima_atencion)
                                        Última atención<br><span class="font-semibold text-zinc-900 dark:text-white">{{ \Carbon\CarbonImmutable::parse($paciente->ultima_atencion)->timezone(config('app.timezone'))->format('d/m/Y') }}</span>
                                    @else
                                        Sin atenciones
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('pacientes.index', ['q' => trim($texto)]) }}" wire:navigate class="block border-t border-zinc-100 px-4 py-2.5 text-sm font-semibold text-accent-content hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800">Ver todos en Pacientes →</a>
            @endif
        </div>
    @endif
</div>
