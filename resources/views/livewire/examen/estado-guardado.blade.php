<div class="flex flex-wrap items-center gap-4">
    <p role="status" class="text-sm text-zinc-600 dark:text-zinc-300">
        <span x-show="guardando">Guardando…</span>
        <span x-show="! guardando && fallo" x-cloak class="font-semibold text-red-700 dark:text-red-400">No se pudo guardar</span>
        <span x-show="! guardando && ! fallo && sucio" x-cloak>Cambios sin guardar</span>
        <span x-show="! guardando && ! fallo && ! sucio">{{ $errors->has('respuestas.*') ? 'Guardado, salvo los datos con error' : ( $examen->guardado_en ? 'Guardado a las '.$examen->guardado_en->timezone(config('app.timezone'))->format('H:i') : 'Sin cambios') }}</span>
    </p>
    <flux:button x-on:click="llamar('guardar')">Guardar ahora</flux:button>
    <flux:button variant="primary" x-on:click="llamar('seguirDespues')" x-bind:disabled="guardando">Guardar y seguir después</flux:button>
</div>
