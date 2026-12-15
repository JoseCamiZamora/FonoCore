@php
    $puntajes = \App\Support\Examenes\Vhi10Historia::deExamen($examen);
    $escala = \App\Domain\Voz\CalculadoraVhi10::ESCALA;
@endphp
<table class="datos">
    <tr><th style="width: 5%">N.º</th><th>Pregunta</th><th style="width: 15%">Dominio</th><th style="width: 20%">Respuesta</th></tr>
    @foreach ($bloque['preguntas'] as $item => $pregunta)
        <tr><td>{{ $item }}</td><td>{{ $pregunta['texto'] }}</td><td>{{ $pregunta['dominio']->etiqueta() }}</td><td>{{ isset($puntajes[$item]) ? "{$puntajes[$item]} · {$escala[$puntajes[$item]]}" : '—' }}</td></tr>
    @endforeach
</table>
