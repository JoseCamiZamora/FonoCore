{{--
    Umbrales de vía aérea y audiograma (HC-F3-03; plan §3.4). Al salir de cada celda el servidor recalcula y vuelve a
    pintar el audiograma (SVG del componente <x-audiograma>, el mismo del PDF). Con la base vigente, muestra la
    diferencia y resalta los cambios significativos que encontró el cálculo.
--}}
@php
    $base = $calculos['base']['umbrales'] ?? null;
    $cambios = collect($calculos['cambios'] ?? [])->map(fn ($c) => $c['oido'].'.'.$c['frecuencia'])->all();
    $oidos = ['derecho' => ['simbolo' => '○', 'nombre' => 'Derecho', 'texto' => 'text-red-700 dark:text-red-400'], 'izquierdo' => ['simbolo' => '✕', 'nombre' => 'Izquierdo', 'texto' => 'text-blue-700 dark:text-blue-400']];
    $nivel = fn (?array $u) => $u === null ? '—' : ($u['no_respuesta'] ? 'NR' : $u['db']);
@endphp
<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:text class="text-sm">
            Vía aérea, en dB.
            @if ($editable)
                Escriba el valor y pase al siguiente con la tecla Tab; del último del oído derecho pasa al izquierdo. Se aceptan valores de {{ $parametros->dbMinimo }} a {{ $parametros->dbMaximo }}, de {{ $parametros->pasoDb }} en {{ $parametros->pasoDb }}.
            @endif
        </flux:text>
        @if ($calculos['base'] ?? null)
            <flux:badge size="sm" color="zinc">Base vigente: {{ $calculos['base']['fecha'] }}</flux:badge>
        @endif
    </div>

    <div class="overflow-x-auto">
        <table @class(["w-full border-collapse text-sm", "min-w-[42rem]" => $editable, "min-w-[32rem]" => ! $editable])>
            <caption class="sr-only">Umbrales por oído y frecuencia</caption>
            <thead>
                <tr>
                    <th scope="col" class="w-28 px-2 py-2 text-start font-medium text-zinc-600 dark:text-zinc-300">Frecuencia (Hz)</th>
                    @foreach ($parametros->frecuencias as $frecuencia)
                        <th scope="col" class="px-1 py-2 text-center font-semibold tabular-nums">{{ $frecuencia }}</th>
                    @endforeach
                </tr>
            </thead>
            @foreach ($oidos as $oido => $o)
                <tbody wire:key="umbrales-{{ $oido }}" @if ($editable) x-on:keydown.tab="saltarDeOido($event)" @endif class="border-t border-zinc-200 dark:border-zinc-700">
                    <tr>
                        <th scope="row" class="px-2 py-2 text-start font-semibold {{ $o['texto'] }}"><span aria-hidden="true">{{ $o['simbolo'] }}</span> {{ $o['nombre'] }}</th>
                        @foreach ($parametros->frecuencias as $frecuencia)
                            @php($valido = $umbralesValidos[$oido][$frecuencia] ?? null)
                            <td class="px-1 py-1.5">
                                @if ($editable)
                                    @php($celda = $umbrales[$oido][$frecuencia] ?? ['db' => '', 'modo' => 'normal'])
                                    @php($mal = $celda['modo'] !== 'no_respuesta' && trim($celda['db']) !== '' && $valido === null)
                                    @if ($celda['modo'] === 'no_respuesta')
                                        <span class="flex min-h-11 items-center justify-center rounded-lg border border-zinc-300 bg-zinc-100 font-semibold dark:border-zinc-600 dark:bg-zinc-800">NR</span>
                                    @else
                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            maxlength="4"
                                            data-dato="umbrales.{{ $oido }}.{{ $frecuencia }}"
                                            wire:model.live.blur="umbrales.{{ $oido }}.{{ $frecuencia }}.db"
                                            aria-label="Oído {{ $oido }}, {{ $frecuencia }} hercios, en decibeles"
                                            @if ($mal) aria-invalid="true" @endif
                                            @class([
                                                'min-h-11 w-full min-w-14 rounded-lg text-center text-base font-semibold tabular-nums',
                                                'border-2 border-red-700 bg-red-50 dark:bg-red-950' => $mal,
                                                'border border-zinc-300 bg-white dark:border-zinc-600 dark:bg-zinc-800' => ! $mal,
                                            ])
                                        />
                                    @endif
                                @else
                                    <span class="block text-center text-base font-semibold tabular-nums">{{ $nivel($valido) }}@if ($valido['enmascarado'] ?? false)<span class="text-xs font-normal"> E</span>@endif</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    @if ($editable)
                        <tr>
                            <th scope="row" class="px-2 py-1 text-start text-xs font-medium text-zinc-600 dark:text-zinc-300">Modo</th>
                            @foreach ($parametros->frecuencias as $frecuencia)
                                <td class="px-1 py-1">
                                    <select
                                        wire:model.live="umbrales.{{ $oido }}.{{ $frecuencia }}.modo"
                                        aria-label="Modo de oído {{ $oido }} en {{ $frecuencia }} hercios"
                                        class="min-h-11 w-full rounded-lg border border-zinc-300 bg-white px-1 text-xs dark:border-zinc-600 dark:bg-zinc-800"
                                    >
                                        <option value="normal">Normal</option>
                                        <option value="enmascarado">Enmasc.</option>
                                        <option value="no_respuesta">No resp.</option>
                                    </select>
                                </td>
                            @endforeach
                        </tr>
                    @endif
                    @if ($base !== null)
                        <tr class="text-zinc-600 dark:text-zinc-300">
                            <th scope="row" class="px-2 py-1 text-start text-xs font-medium">Base</th>
                            @foreach ($parametros->frecuencias as $frecuencia)
                                <td class="px-1 py-1 text-center tabular-nums">{{ $nivel($base[$oido][$frecuencia] ?? null) }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <th scope="row" class="px-2 py-1 text-start text-xs font-medium text-zinc-600 dark:text-zinc-300">Cambio</th>
                            @foreach ($parametros->frecuencias as $frecuencia)
                                @php($antes = $base[$oido][$frecuencia]['db'] ?? null)
                                @php($ahora = $umbralesValidos[$oido][$frecuencia]['db'] ?? null)
                                @php($resaltar = in_array("{$oido}.{$frecuencia}", $cambios, true))
                                <td @class(['px-1 py-1 text-center tabular-nums', 'bg-amber-50 font-bold text-amber-900 dark:bg-amber-950 dark:text-amber-200' => $resaltar, 'text-zinc-600 dark:text-zinc-300' => ! $resaltar])>
                                    @if ($umbralesValidos[$oido][$frecuencia]['no_respuesta'] ?? false)
                                        NR
                                    @else
                                        {{ $antes === null || $ahora === null ? '—' : ($ahora - $antes > 0 ? '+' : '').($ahora - $antes) }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endif
                </tbody>
            @endforeach
        </table>
    </div>

    @if ($editable)
        @php($erroresUmbrales = collect($errors->getMessages())->filter(fn ($m, $clave) => str_starts_with($clave, 'umbrales.'))->flatten()->unique())
        @if ($erroresUmbrales->isNotEmpty())
            <flux:callout variant="danger" icon="exclamation-triangle" heading="Revise los umbrales">
                <flux:callout.text>
                    <ul class="list-disc ps-5">
                        @foreach ($erroresUmbrales as $mensaje)
                            <li>{{ $mensaje }}</li>
                        @endforeach
                    </ul>
                </flux:callout.text>
            </flux:callout>
        @endif
    @endif

    <figure class="flex flex-col items-center gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
        <figcaption class="self-start font-semibold">Audiograma</figcaption>
        <div class="w-full max-w-[520px] overflow-hidden rounded-lg [&>svg]:h-auto [&>svg]:w-full">
            <x-audiograma :umbrales="$umbralesValidos" :frecuencias="$parametros->frecuencias" />
        </div>
        <p class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
            <span class="text-red-700 dark:text-red-400">○ Oído derecho (△ enmascarado)</span>
            <span class="text-blue-700 dark:text-blue-400">✕ Oído izquierdo (□ enmascarado)</span>
            <span>Flecha: sin respuesta</span>
        </p>
    </figure>
</div>
