{{-- La profesional decide si SAL, ELI y Larsen van en el informe (campo incluir_escalas_informe). --}}
@php
    $conEscalas = ($examen->respuestas['incluir_escalas_informe'] ?? null) !== 'no';
    $numero = fn (?float $n) => $n === null ? '—' : str_replace('.', ',', (string) round($n, 1));
    $escala = fn (?array $g) => $g === null ? '—' : $numero($g['valor']).' · '.$g['grado'].' ('.$g['descripcion'].')';
@endphp
<table class="datos junto">
    <tr><th style="width: 16%">Cálculo</th><th>Oído derecho</th><th>Oído izquierdo</th></tr>
    <tr><th>PTA (dB)</th>@foreach (['derecho', 'izquierdo'] as $oido)<td>{{ $numero($calculos['oidos'][$oido]['pta'] ?? null) }}</td>@endforeach</tr>
    @if ($conEscalas)
    @foreach (['sal' => 'SAL', 'eli' => 'ELI'] as $clave => $nombre)
        <tr><th>{{ $nombre }}</th>@foreach (['derecho', 'izquierdo'] as $oido)<td>{{ $escala($calculos['oidos'][$oido][$clave] ?? null) }}</td>@endforeach</tr>
    @endforeach
    <tr><th>Larsen</th>@foreach (['derecho', 'izquierdo'] as $oido)<td>{{ $calculos['oidos'][$oido]['larsen']['grado'] ?? '—' }}</td>@endforeach</tr>
    @endif
</table>
