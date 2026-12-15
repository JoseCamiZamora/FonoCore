@if (($calculos['base'] ?? null) === null)
    <p>El trabajador no tenía audiometría base.</p>
@else
    <p>Comparada con la audiometría base del {{ $calculos['base']['fecha'] }}.@if ($calculos['confirma'] ?? null) Es la audiometría de confirmación del cambio encontrado el {{ $calculos['confirma']['fecha'] }}.@endif</p>
    @if (($calculos['cambios'] ?? []) === [])
        <p>Sin cambios significativos.</p>
    @else
        <ul>
            @foreach ($calculos['cambios'] as $cambio)
                <li>{{ $cambio['oido'] === 'derecho' ? 'Oído derecho' : 'Oído izquierdo' }}, {{ $cambio['frecuencia'] }} Hz: {{ ($cambio['no_respuesta'] ?? false) ? "sin respuesta (la base tenía {$cambio['base']} dB)" : "+{$cambio['diferencia']} dB" }}</li>
            @endforeach
        </ul>
    @endif
@endif
