{{-- Puntaje del VHI-10, total y por dominio (HC-F4-01). En una historia cerrada, como salió al cerrar. --}}
@php($vhi = $calculos['vhi10'] ?? null)
<div class="flex flex-col gap-4">
    @if ($calculos['simulados'] ?? false)
        <flux:callout variant="warning" icon="beaker" heading="Punto de corte de prueba: todavía no es el de la profesional." />
    @endif
    @if ($vhi)
        <dl class="flex flex-wrap items-end gap-x-10 gap-y-4">
            <div>
                <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ $vhi['respondidas'] < \App\Domain\Voz\CalculadoraVhi10::PREGUNTAS ? 'Puntaje parcial' : 'Puntaje total' }}</dt>
                <dd class="text-4xl font-bold tabular-nums">{{ $vhi['total'] }} <span class="text-base font-medium text-zinc-600 dark:text-zinc-300">de {{ \App\Domain\Voz\CalculadoraVhi10::MAXIMO }}</span></dd>
            </div>
            @foreach (\App\Domain\Voz\DominioVhi10::cases() as $dominio)
                <div>
                    <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ $dominio->etiqueta() }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $vhi['dominios'][$dominio->value]['puntaje'] }} de {{ $vhi['dominios'][$dominio->value]['maximo'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
</div>
