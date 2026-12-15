@php($marcadas = $examen->remisiones()->get())
@if ($marcadas->isEmpty())
    <p>Sin remisiones.</p>
@else
    <ul>@foreach ($marcadas as $remision)<li><strong>{{ $remision->aQuien() }}:</strong> {{ $remision->motivo }}</li>@endforeach</ul>
@endif
