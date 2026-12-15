{{-- Hoja base de la historia y el certificado (HC-F5-01). dompdf no tiene flex ni grid: se maqueta con tablas. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $tipo->etiqueta() }}</title>
    <style>
        @page { margin: 38pt 45pt 60pt; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; line-height: 1.15; color: #1b2430; }
        h1 { margin: 12pt 0 2pt; font-size: 14pt; line-height: 1.2; }
        h2 { margin: 10pt 0 5pt; padding-bottom: 2pt; border-bottom: 1.2pt solid #0b5f5f; font-size: 10pt; color: #0b5f5f; page-break-after: avoid; }
        h3 { margin: 7pt 0 3pt; font-size: 8.5pt; page-break-after: avoid; }
        p { margin: 0 0 4pt; }
        ul { margin: 0; padding-left: 14pt; }
        table { width: 100%; border-collapse: collapse; }
        .datos td, .datos th { padding: 2.5pt 4pt; border: 0.7pt solid #c9d1da; text-align: left; vertical-align: top; }
        .datos th { background: #eef3f3; font-weight: bold; }
        .datos tr { page-break-inside: avoid; }
        .derecha { text-align: right !important; }
        .gris { color: #4a5562; }
        .texto { white-space: pre-line; }
        .junto { page-break-inside: avoid; }
        .aviso { margin: 8pt 0 0; padding: 4pt 6pt; border: 1pt solid #b91c1c; color: #b91c1c; font-weight: bold; }
        .sello { position: fixed; top: 280pt; left: 0; right: 0; text-align: center; font-size: 62pt; font-weight: bold; color: #b91c1c; opacity: 0.1; transform: rotate(-32deg); }
    </style>
</head>
<body>
    @if ($avisos !== [])
        <div class="sello">SIN VALIDEZ</div>
    @endif

    <table style="border-bottom: 0.7pt solid #c9d1da">
        <tr>
            @if ($ips->logo)
                <td style="width: 78pt; padding-bottom: 8pt; vertical-align: middle"><img src="{{ $ips->logo }}" alt="" style="max-width: 70pt; max-height: 44pt"></td>
            @endif
            <td style="padding-bottom: 8pt; vertical-align: middle">
                <strong style="font-size: 10.5pt">{{ $ips->razonSocial }}</strong><br>
                <span class="gris">NIT {{ $ips->nit }} · Código de habilitación {{ $ips->codigoHabilitacion }}<br>{{ $ips->contacto }}</span>
            </td>
            <td class="derecha" style="width: 165pt; padding-bottom: 8pt; vertical-align: middle">
                <strong>{{ $tipo->etiqueta() }}</strong><br><span class="gris">@yield('referencia')</span>
            </td>
        </tr>
    </table>

    @if ($avisos !== [])
        <p class="aviso">Documento de prueba, sin validez: {{ implode('; ', $avisos) }}.</p>
    @endif

    @yield('contenido')
</body>
</html>
