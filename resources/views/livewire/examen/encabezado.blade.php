{{-- Barra superior de la historia: de quién es, en qué estado está y, a la derecha, lo que pase cada pantalla. --}}
@php($paciente = $examen->orden->paciente)
<header class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-4 sm:px-8">
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
            @if ($salir ?? false)
                <flux:button variant="ghost" icon="arrow-left" x-on:click="salir('{{ route('agenda.index') }}')">Agenda</flux:button>
            @else
                <flux:button variant="ghost" icon="arrow-left" :href="route('agenda.index')" wire:navigate>Agenda</flux:button>
            @endif
            <div>
                <p class="text-lg font-semibold">{{ $paciente->nombre_completo }}</p>
                <flux:text class="text-sm">{{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }} · Orden {{ $examen->orden->numero }} · {{ $examen->tipoExamen->nombre }}</flux:text>
            </div>
            <x-estado-examen :examen="$examen" :con-nombre="false" />
        </div>
        @isset($acciones)
            @include($acciones)
        @endisset
    </div>
</header>
