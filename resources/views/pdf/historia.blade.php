{{-- Historia clínica completa (HC-F5-01): reservada, para el trabajador y el archivo. --}}
@extends('pdf.base')

@section('referencia')
    Orden {{ $examen->orden->numero }}<br>{{ $examen->tipoExamen->nombre }}
@endsection

@section('contenido')
    <h1>Historia clínica de fonoaudiología ocupacional</h1>
    <p class="gris">Documento reservado. Se entrega solo al trabajador. Fecha del examen: {{ $examen->iniciado_en?->timezone(config('app.timezone'))->format('d/m/Y') }}.</p>

    @foreach ($encabezado as $grupo)
        <h2>{{ $grupo['titulo'] }}</h2>
        @include('pdf.pares', ['pares' => $grupo['datos']])
    @endforeach

    @foreach ($secciones as $seccion)
        <h2>{{ $seccion['titulo'] }}</h2>
        @foreach ($seccion['bloques'] as $bloque)
            @if ($bloque['titulo'] && ! ($loop->first && $bloque['titulo'] === $seccion['titulo']))
                <h3>{{ $bloque['titulo'] }}</h3>
            @endif
            @if ($bloque['widget'])
                @includeIf('pdf.widgets.'.$bloque['widget']->value)
            @endif
            @if ($bloque['positivos'] !== [] || $bloque['negativos'] !== [])
                <div class="junto">
                <p><strong>Positivos:</strong> {{ $bloque['positivos'] === [] ? 'ninguno' : implode(', ', $bloque['positivos']) }}.</p>
                <p><strong>Negativos:</strong> {{ $bloque['negativos'] === [] ? 'ninguno' : implode(', ', $bloque['negativos']) }}.</p>
                </div>
            @endif
            @if ($bloque['cortos'] !== [])
                @include('pdf.pares', ['pares' => $bloque['cortos']])
            @endif
            @foreach ($bloque['tablas'] as $tabla)
                @if ($tabla['filas'] === [])
                    <p>No refiere.</p>
                @else
                    <table class="datos">
                        <tr>@foreach ($tabla['columnas'] as $columna)<th>{{ $columna }}</th>@endforeach</tr>
                        @foreach ($tabla['filas'] as $fila)
                            <tr>@foreach ($fila as $celda)<td>{{ $celda }}</td>@endforeach</tr>
                        @endforeach
                    </table>
                @endif
            @endforeach
            @foreach ($bloque['largos'] as $largo)
                <p style="margin-top: 4pt"><strong>{{ $largo['etiqueta'] }}:</strong> <span class="texto">{{ $largo['valor'] }}</span></p>
            @endforeach
            @if ($bloque['vacios'] !== [])
                <p class="gris" style="margin-top: 3pt">Sin dato: {{ implode(', ', $bloque['vacios']) }}.</p>
            @endif
        @endforeach
    @endforeach

    @include('pdf.firma')

    @if ($notas->isNotEmpty())
        <h2>Notas aclaratorias</h2>
        @foreach ($notas as $nota)
            <p><strong>{{ $nota->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ $nota->usuario->name }} · {{ $nota->motivo }}</strong><br><span class="texto">{{ $nota->texto }}</span></p>
            @if ($nota->corrigeCertificado())
                <p>Corrige el certificado de la empresa. Resultado: {{ $nota->certificado_resultado->etiqueta() }}. Restricciones: <span class="texto">{{ $nota->certificado_restricciones ?? 'ninguna' }}</span></p>
            @endif
        @endforeach
    @endif
@endsection
