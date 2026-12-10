<svg xmlns="http://www.w3.org/2000/svg" width="{{ $ancho }}" height="{{ $alto }}" viewBox="0 0 {{ $ancho }} {{ $alto }}" role="img" aria-label="Audiograma, vía aérea">
    <rect x="{{ $izquierda() }}" y="{{ $arriba() }}" width="{{ $derecha() - $izquierda() }}" height="{{ $abajo() - $arriba() }}" fill="#ffffff" stroke="#6b7280" stroke-width="1" />

    {{-- Rejilla de niveles (dB HL) --}}
    @foreach ($nivelesDb() as $db)
        <line x1="{{ $izquierda() }}" y1="{{ $y($db) }}" x2="{{ $derecha() }}" y2="{{ $y($db) }}" stroke="{{ $db === 0 ? '#6b7280' : '#d1d5db' }}" stroke-width="{{ $db === 0 ? 1 : 0.5 }}" />
        <text x="{{ $izquierda() - 6 }}" y="{{ $y($db) + 3 }}" font-family="Helvetica" font-size="9" text-anchor="end" fill="#374151">{{ $db }}</text>
    @endforeach

    {{-- Rejilla de frecuencias (Hz) --}}
    @foreach ($frecuencias as $frecuencia)
        <line x1="{{ $x($frecuencia) }}" y1="{{ $arriba() }}" x2="{{ $x($frecuencia) }}" y2="{{ $abajo() }}" stroke="#d1d5db" stroke-width="0.5" />
        <text x="{{ $x($frecuencia) }}" y="{{ $arriba() - 8 }}" font-family="Helvetica" font-size="9" text-anchor="middle" fill="#374151">{{ $etiquetaFrecuencia($frecuencia) }}</text>
    @endforeach

    {{-- Oído derecho: círculos rojos --}}
    @if ($trazo('derecho') !== '')
        <polyline points="{{ $trazo('derecho') }}" fill="none" stroke="#dc2626" stroke-width="1.5" />
    @endif
    @foreach ($puntos('derecho') as $punto)
        <circle cx="{{ $punto['x'] }}" cy="{{ $punto['y'] }}" r="5" fill="#ffffff" stroke="#dc2626" stroke-width="1.5" data-oido="derecho" />
    @endforeach

    {{-- Oído izquierdo: X azules --}}
    @if ($trazo('izquierdo') !== '')
        <polyline points="{{ $trazo('izquierdo') }}" fill="none" stroke="#2563eb" stroke-width="1.5" stroke-dasharray="4,3" />
    @endif
    @foreach ($puntos('izquierdo') as $punto)
        <g data-oido="izquierdo">
            <line x1="{{ $punto['x'] - 4.5 }}" y1="{{ $punto['y'] - 4.5 }}" x2="{{ $punto['x'] + 4.5 }}" y2="{{ $punto['y'] + 4.5 }}" stroke="#2563eb" stroke-width="1.5" />
            <line x1="{{ $punto['x'] - 4.5 }}" y1="{{ $punto['y'] + 4.5 }}" x2="{{ $punto['x'] + 4.5 }}" y2="{{ $punto['y'] - 4.5 }}" stroke="#2563eb" stroke-width="1.5" />
        </g>
    @endforeach
</svg>
