{{-- Comparación con la audiometría base vigente (HC-F3-03; plan §3.7). La decisión de usar este examen como base es un campo del bloque. --}}
@php
    $etiquetaOido = fn (string $o) => $o === 'derecho' ? 'Oído derecho' : 'Oído izquierdo';
@endphp
<div class="flex flex-col gap-2 text-sm">
    @if (($calculos['base'] ?? null) === null)
        <flux:text>El trabajador no tiene audiometría base.</flux:text>
    @else
        <flux:text>Se compara con la audiometría base del {{ $calculos['base']['fecha'] }}.</flux:text>
        @if ($calculos['confirma'] ?? null)
            <flux:callout variant="secondary" icon="information-circle" heading="Esta es la audiometría de confirmación del cambio encontrado el {{ $calculos['confirma']['fecha'] }}." />
        @endif
        @if (! ($calculos['comparada'] ?? false))
            <flux:text>Complete los umbrales para comparar.</flux:text>
        @elseif (($calculos['cambios'] ?? []) === [])
            <flux:callout variant="success" icon="check-circle" heading="No hay cambios significativos frente a la base." />
        @else
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Hay cambios significativos frente a la base. Están resaltados en la tabla de umbrales.">
                <flux:callout.text>
                    <ul class="list-disc ps-5">
                        @foreach ($calculos['cambios'] as $cambio)
                            <li>{{ $etiquetaOido($cambio['oido']) }}, {{ $cambio['frecuencia'] }} Hz: {{ ($cambio['no_respuesta'] ?? false) ? "sin respuesta (la base tenía {$cambio['base']} dB)" : "+{$cambio['diferencia']} dB" }}</li>
                        @endforeach
                    </ul>
                </flux:callout.text>
            </flux:callout>
        @endif
    @endif
</div>
