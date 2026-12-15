@php($marcadas = $examen->recomendaciones()->pluck('nombre'))
@if ($marcadas->isEmpty())
    <p>Sin recomendaciones marcadas.</p>
@else
    <ul>@foreach ($marcadas as $nombre)<li>{{ $nombre }}</li>@endforeach</ul>
@endif
