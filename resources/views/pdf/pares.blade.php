{{-- Datos cortos, dos por renglón: [['etiqueta' => ..., 'valor' => ...], ...] --}}
<table class="datos junto">
    @foreach (array_chunk($pares, 2) as $fila)
        <tr>
            @foreach ($fila as $par)
                <th style="width: 19%">{{ $par['etiqueta'] }}</th>
                <td @if (count($fila) === 1) colspan="3" @else style="width: 31%" @endif>{{ $par['valor'] }}</td>
            @endforeach
        </tr>
    @endforeach
</table>
