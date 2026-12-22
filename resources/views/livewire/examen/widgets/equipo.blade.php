{{--
    Audiómetro del examen (HC-F3-03). Si la calibración estaba vencida el día del examen, se avisa y se deja seguir;
    al cerrar queda anotado en la historia (decisión del 14 de diciembre de 2026).
--}}
@php
    $dia = ($examen ?? $this->examen)->iniciado_en?->timezone(config('app.timezone'))->startOfDay();
    $elegido = $editable ? $this->equipos->firstWhere('id', (int) $equipoId) : ($examen ?? $this->examen)->equipo;
@endphp
<div class="flex flex-col gap-2 sm:max-w-xl">
    @if ($editable)
        <flux:select data-dato="equipo_id" wire:model.live="equipoId" label="Audiómetro *">
            <flux:select.option value="">Elija una opción</flux:select.option>
            @foreach ($this->equipos as $equipo)
                <flux:select.option wire:key="equipo-{{ $equipo->id }}" :value="$equipo->id">{{ $equipo->descripcion() }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($this->equipos->isEmpty())
            <flux:text class="text-sm">No hay audiómetros registrados. Pídale al administrador que los registre en Configuración › Equipos.</flux:text>
        @endif
        <flux:error name="equipo_id" />
    @else
        <dl class="flex flex-wrap justify-between gap-x-4 border-t border-zinc-100 py-2 text-sm dark:border-zinc-800">
            <dt class="text-zinc-600 dark:text-zinc-300">Audiómetro</dt>
            <dd class="font-medium">{{ $elegido?->descripcion() ?? '—' }}</dd>
        </dl>
    @endif

    @if ($elegido)
        @if ($elegido->calibracionVencida($dia))
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Calibración vencida el {{ $elegido->vence_en->format('d/m/Y') }}.">
                <flux:callout.text>{{ match (true) {
                    $editable => 'Puede continuar, pero el aviso quedará en la historia.',
                    ($examen ?? $this->examen)->estado === \App\Enums\EstadoExamen::Cerrado => 'El aviso quedó en la historia.',
                    default => 'El aviso quedará en la historia al cerrarla.',
                } }}</flux:callout.text>
            </flux:callout>
        @else
            <flux:text class="text-sm">Calibrado el {{ $elegido->calibrado_en->format('d/m/Y') }}. Vence el {{ $elegido->vence_en->format('d/m/Y') }}.</flux:text>
        @endif
    @endif
</div>
