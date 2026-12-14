@props(['examen', 'size' => 'sm'])
{{-- Enlace a la historia clínica ya abierta: continuar la propia, o verla. Nada si no se puede ver o no se ha abierto. --}}
@if ($examen->plantilla_id !== null)
    @if ($examen->estado === \App\Enums\EstadoExamen::EnProceso && auth()->user()?->can('diligenciar', $examen))
        <flux:button :size="$size" variant="primary" :href="route('hc.diligenciar', $examen)" wire:navigate :aria-label="'Continuar la historia de '.$examen->tipoExamen->nombre">Continuar</flux:button>
    @elsecan('verClinico', $examen)
        <flux:button :size="$size" :href="route('hc.ver', $examen)" wire:navigate :aria-label="'Ver la historia de '.$examen->tipoExamen->nombre">Ver historia</flux:button>
    @endif
@endif
