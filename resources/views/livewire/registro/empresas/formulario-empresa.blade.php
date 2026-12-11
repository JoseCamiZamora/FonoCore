<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <flux:link :href="$rutaListado" wire:navigate>← Volver a empresas</flux:link>

    <flux:heading size="xl" level="1">{{ $editando ? 'Editar empresa' : 'Nueva empresa' }}</flux:heading>

    <form wire:submit="guardar" class="flex flex-col gap-6">
        @include('livewire.registro.empresas.campos-empresa')

        @if ($empresaConMismoNit)
            <flux:callout variant="warning" icon="exclamation-triangle">
                <flux:callout.text>
                    El NIT ya es de «{{ $empresaConMismoNit->razon_social }}»{{ $empresaConMismoNit->activo ? '' : ', que está inactiva' }}.
                    @if ($puedeAbrirla)
                        <flux:link :href="route($prefijo.'empresas.editar', $empresaConMismoNit)" wire:navigate>Abrirla</flux:link>
                    @elseif (! $empresaConMismoNit->activo)
                        Pida al Super admin que la reactive.
                    @endif
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="flex flex-wrap justify-end gap-3 border-t border-zinc-200 pt-6 dark:border-zinc-700">
            <flux:button :href="$rutaListado" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Guardar empresa</flux:button>
        </div>
    </form>
</div>
