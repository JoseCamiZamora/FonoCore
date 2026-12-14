@props(['examen', 'conNombre' => true])
{{-- Estado de un examen, con su nombre. --}}
<flux:badge size="sm" :color="match ($examen->estado) {
    \App\Enums\EstadoExamen::Asignado => 'teal',
    \App\Enums\EstadoExamen::EnProceso => 'blue',
    \App\Enums\EstadoExamen::Cerrado => 'green',
    \App\Enums\EstadoExamen::NoSePresento => 'red',
    \App\Enums\EstadoExamen::Aplazado => 'amber',
    \App\Enums\EstadoExamen::Cancelado => 'zinc',
}">{{ $conNombre ? $examen->tipoExamen->nombre.' · ' : '' }}{{ $examen->estado->etiqueta() }}</flux:badge>
