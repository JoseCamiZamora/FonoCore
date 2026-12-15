{{-- Navegación de la semana (App\Livewire\Agenda\ConSemana). Recibe $tituloSemana. --}}
<div class="flex flex-wrap items-center gap-2">
    <flux:button icon="chevron-left" wire:click="semanaAnterior" aria-label="Semana anterior" />
    <span class="px-1 text-sm font-semibold" aria-live="polite">{{ $tituloSemana }}</span>
    <flux:button icon="chevron-right" wire:click="semanaSiguiente" aria-label="Semana siguiente" />
    <flux:button wire:click="irAHoy">Hoy</flux:button>
</div>
