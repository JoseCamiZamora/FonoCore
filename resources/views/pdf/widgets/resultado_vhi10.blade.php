@if ($vhi = $calculos['vhi10'] ?? null)
    <p><strong>Puntaje total: {{ $vhi['total'] }} de {{ \App\Domain\Voz\CalculadoraVhi10::MAXIMO }}.</strong>
        @foreach (\App\Domain\Voz\DominioVhi10::cases() as $dominio) {{ $dominio->etiqueta() }}: {{ $vhi['dominios'][$dominio->value]['puntaje'] }} de {{ $vhi['dominios'][$dominio->value]['maximo'] }}.@endforeach
    </p>
@endif
