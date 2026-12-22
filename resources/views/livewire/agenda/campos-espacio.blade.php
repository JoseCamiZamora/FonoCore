{{-- Campos de un espacio (DisponibilidadForm). Recibe $campo: "form" o "edicion". --}}
<div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
    <flux:input wire:model.live.blur="{{ $campo }}.fecha" type="date" label="Fecha" required :min="now()->format('Y-m-d')" />
    <flux:input wire:model.live.blur="{{ $campo }}.desde" type="time" label="Desde" required />
    <flux:input wire:model.live.blur="{{ $campo }}.hasta" type="time" label="Hasta" required />
    <flux:input
        wire:model.live.blur="{{ $campo }}.duracion"
        type="number"
        label="Minutos por cita"
        required
        :min="config('clinico.cita_minutos_minimo')"
        :max="config('clinico.cita_minutos_maximo')"
    />
</div>
