{{-- Certificado para la empresa (HC-F5-01). Recibe solo $certificado (ContenidoCertificado): no agregar aquí el examen ni sus respuestas. --}}
@extends('pdf.base')

@section('referencia')
    Orden {{ $certificado['orden'] }}<br>{{ $certificado['examen'] }}
@endsection

@section('contenido')
    <h1>Certificado de evaluación ocupacional</h1>
    <p class="gris">{{ $certificado['examen'] }}</p>

    @if ($certificado['corregido'])
        <p><strong>Certificado corregido el {{ $certificado['corregido'] }}.</strong> Reemplaza las versiones anteriores.</p>
    @endif

    <h2>Trabajador y evaluación</h2>
    @include('pdf.pares', ['pares' => array_map(fn ($etiqueta, $valor) => ['etiqueta' => $etiqueta, 'valor' => $valor], array_keys($certificado['datos']), $certificado['datos'])])

    <h2>Resultado</h2>
    <table class="junto" style="border: 1.5pt solid #1b2430">
        <tr><td style="width: 150pt; padding: 9pt 12pt">Resultado de la evaluación</td><td style="padding: 9pt 12pt; font-size: 16pt; font-weight: bold">{{ $certificado['resultado'] }}</td></tr>
    </table>

    <h2>Restricciones</h2>
    <p class="texto">{{ $certificado['restricciones'] ?? 'Ninguna.' }}</p>

    @foreach (['Recomendaciones' => $certificado['recomendaciones'], 'Remisiones' => $certificado['remisiones']] as $titulo => $lista)
        <h2>{{ $titulo }}</h2>
        @if ($lista === [])
            <p>Ninguna.</p>
        @else
            <ul>@foreach ($lista as $item)<li>{{ $item }}</li>@endforeach</ul>
        @endif
    @endforeach

    @include('pdf.firma')

    <p class="gris" style="margin-top: 14pt; font-size: 7.5pt">Este certificado no incluye antecedentes, respuestas ni diagnósticos: esa información es reservada y solo se entrega al trabajador (Resolución 1843 de 2025, Resolución 1995 de 1999 y Ley 1581 de 2012).</p>
@endsection
