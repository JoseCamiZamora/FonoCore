<table class="junto" style="width: 230pt; margin-top: 16pt">
    <tr><td style="height: 46pt; vertical-align: bottom"><img src="{{ $firma['imagen'] }}" alt="Firma" style="max-width: 170pt; max-height: 44pt"></td></tr>
    <tr>
        <td style="padding-top: 3pt; border-top: 0.8pt solid #1b2430">
            <strong>{{ $firma['nombre'] }}</strong><br>{{ $firma['especialidad'] }} · Registro {{ $firma['registro'] }}<br>
            <span class="gris">Firmado el {{ $firma['cuando'] }}</span>
        </td>
    </tr>
</table>
