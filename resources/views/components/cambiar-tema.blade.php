{{-- Cambia entre modo claro y oscuro. La elección queda en el navegador; el valor inicial es claro (partials/tema). --}}
@props(['menu' => false])

@if ($menu)
    <flux:menu.item icon="moon" class="dark:hidden" x-data x-on:click="$flux.dark = true">Modo oscuro</flux:menu.item>
    <flux:menu.item icon="sun" class="hidden dark:flex" x-data x-on:click="$flux.dark = false">Modo claro</flux:menu.item>
@else
    <flux:button type="button" variant="ghost" size="sm" icon="moon" class="dark:hidden" x-data x-on:click="$flux.dark = true">Modo oscuro</flux:button>
    <flux:button type="button" variant="ghost" size="sm" icon="sun" class="hidden! dark:inline-flex!" x-data x-on:click="$flux.dark = false">Modo claro</flux:button>
@endif
