{{-- Umbrales y audiograma. dompdf no dibuja <svg> en línea: va como imagen dentro de una caja de alto fijo (spike de F0). --}}
@php
    $parametros = \App\Support\Examenes\ParametrosClinicos::audiometria();
    $umbrales = \App\Support\Examenes\UmbralesHistoria::deExamen($examen);
    $svg = \Illuminate\Support\Facades\Blade::renderComponent(new \App\View\Components\Audiograma($umbrales, $parametros->frecuencias));
    $nivel = fn (?array $u) => $u === null ? '—' : ($u['no_respuesta'] ? 'NR' : $u['db'].($u['enmascarado'] ? ' M' : ''));
@endphp
<table class="datos">
    <tr><th>Frecuencia (Hz)</th>@foreach ($parametros->frecuencias as $frecuencia)<th class="derecha">{{ $frecuencia }}</th>@endforeach</tr>
    @foreach (['derecho' => 'Oído derecho (dB)', 'izquierdo' => 'Oído izquierdo (dB)'] as $oido => $nombre)
        <tr><th>{{ $nombre }}</th>@foreach ($parametros->frecuencias as $frecuencia)<td class="derecha">{{ $nivel($umbrales[$oido][$frecuencia] ?? null) }}</td>@endforeach</tr>
    @endforeach
</table>
<p class="gris" style="margin-top: 3pt">Vía aérea. M: con enmascaramiento. NR: no respuesta.</p>
<div class="junto" style="height: 189pt"><img src="{{ \App\Support\Documentos\ImagenPdf::svg($svg) }}" alt="Audiograma" style="display: block; width: 240pt; height: 185pt"></div>
<p><span style="color: #b91c1c">O: oído derecho</span> &nbsp; <span style="color: #1d4ed8">X: oído izquierdo</span></p>
