{{-- Una hora libre de la agenda (Agenda::render). Recibe $inicio y $compacta (columna de la semana o renglón del día). --}}
<button
    type="button"
    wire:key="hora-{{ $inicio->format('Y-m-d-Hi') }}"
    wire:click="abrirHora('{{ $inicio->format('Y-m-d H:i') }}')"
    aria-label="Agendar el {{ $inicio->translatedFormat('l j \d\e F, H:i') }}"
    @class([
        'flex min-h-11 w-full items-center rounded-xl border border-dashed border-zinc-400 text-start hover:border-accent hover:bg-accent/5 dark:border-zinc-500',
        'justify-between gap-2 px-2.5 text-xs' => $compacta,
        'gap-4 px-4 py-2 text-sm' => ! $compacta,
    ])
>
    <span @class(['font-semibold tabular-nums', 'w-14' => ! $compacta])>{{ $inicio->format('H:i') }}</span>
    <span class="text-zinc-600 dark:text-zinc-300">Libre</span>
    @unless ($compacta)
        <span class="ms-auto font-semibold text-accent-content">Agendar</span>
    @endunless
</button>
