<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Spike de PDF: audiograma SVG</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; color: #111827; }
        h1 { font-size: 14pt; margin: 0 0 4pt; }
        h2 { font-size: 11pt; margin: 14pt 0 6pt; }
        .aviso { border: 1px solid #f59e0b; background: #fffbeb; padding: 6pt 8pt; font-size: 9pt; }
        .pie { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 8pt; color: #6b7280; }
        .leyenda span { margin-right: 14pt; }
        .audiograma { height: 300pt; }
        .audiograma img { display: block; width: 390pt; height: 300pt; }
    </style>
</head>
<body>
    <h1>Spike de PDF: audiograma SVG con dompdf</h1>
    <p class="aviso">
        Documento de prueba técnica (F0). Los umbrales son <strong>sintéticos</strong>: no corresponden a ningún paciente
        y este PDF no tiene validez clínica.
    </p>

    <p class="leyenda">
        <span style="color:#dc2626">O Oído derecho (vía aérea)</span>
        <span style="color:#2563eb">X Oído izquierdo (vía aérea)</span>
    </p>

    <h2>Audiograma: SVG del componente &lt;x-audiograma&gt; incrustado como imagen (data-URI)</h2>
    {{-- dompdf no dibuja <svg> en línea: el SVG va como imagen; caja de alto fijo para que no se monte sobre el texto. --}}
    <div class="audiograma">
        <img src="data:image/svg+xml;base64,{{ $svgBase64 }}" alt="Audiograma">
    </div>

    <div class="pie">Generado {{ $generadoEn }} · FonoCore · spike F0</div>
</body>
</html>
