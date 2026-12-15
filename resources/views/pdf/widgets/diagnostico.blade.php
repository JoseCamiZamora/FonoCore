@foreach ($examen->diagnosticos()->with(['cie11', 'cie10'])->get() as $diagnostico)
    <table class="datos junto" style="margin-bottom: 4pt">
        <tr><th colspan="4">{{ $diagnostico->posicion === 1 ? 'Diagnóstico principal' : "Diagnóstico {$diagnostico->posicion}" }}</th></tr>
        @foreach (['CIE-11' => $diagnostico->cie11, 'CIE-10' => $diagnostico->cie10] as $nombre => $codigo)
            @if ($codigo)
                <tr><th style="width: 19%">{{ $nombre }}</th><td colspan="3">{{ $codigo->codigo }} · {{ $codigo->nombre }}</td></tr>
            @endif
        @endforeach
        <tr><th style="width: 19%">Tipo</th><td style="width: 31%">{{ $diagnostico->tipo?->etiqueta() ?? '—' }}</td><th style="width: 19%">Origen</th><td style="width: 31%">{{ $diagnostico->origen?->etiqueta() ?? '—' }}</td></tr>
        @if ($diagnostico->observaciones)
            <tr><th>Observaciones</th><td colspan="3" class="texto">{{ $diagnostico->observaciones }}</td></tr>
        @endif
    </table>
@endforeach
