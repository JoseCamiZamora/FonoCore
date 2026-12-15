{{-- PTA, SAL, ELI y Larsen por oído (HC-F3-03), con el detalle de cada cálculo. En una historia cerrada, como salieron al cerrar. --}}
@php
    $numero = fn (?float $n) => $n === null ? '—' : str_replace('.', ',', (string) round($n, 1));
    $escala = fn (?array $g) => $g === null ? '—' : $numero($g['valor']).' · '.$g['grado'].' ('.$g['descripcion'].')';
    $filas = [
        'PTA (dB)' => fn (array $o) => [$numero($o['pta']), null],
        'SAL' => fn (array $o) => [$escala($o['sal']), $o['sal']['detalle'] ?? null],
        'ELI' => fn (array $o) => [$escala($o['eli']), $o['eli']['detalle'] ?? null],
        'Larsen' => fn (array $o) => [$o['larsen']['grado'] ?? '—', $o['larsen']['detalle'] ?? null],
    ];
@endphp
<div class="flex flex-col gap-3">
    @if ($calculos['simulados'] ?? false)
        <flux:callout variant="warning" icon="beaker" heading="Cálculos con cortes de prueba: todavía no son los de la profesional." />
    @endif
    <div class="overflow-x-auto">
        <table class="w-full min-w-[32rem] border-collapse text-sm">
            <caption class="sr-only">Resultados de la audiometría por oído</caption>
            <thead>
                <tr class="border-b border-zinc-200 text-start dark:border-zinc-700">
                    <th scope="col" class="px-2 py-2 text-start font-medium text-zinc-600 dark:text-zinc-300">Cálculo</th>
                    <th scope="col" class="px-2 py-2 text-start font-semibold text-red-700 dark:text-red-400">Derecho</th>
                    <th scope="col" class="px-2 py-2 text-start font-semibold text-blue-700 dark:text-blue-400">Izquierdo</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($filas as $nombre => $valor)
                    <tr class="border-b border-zinc-100 align-top dark:border-zinc-800">
                        <th scope="row" class="px-2 py-2 text-start font-medium">{{ $nombre }}</th>
                        @foreach (['derecho', 'izquierdo'] as $oido)
                            @php([$texto, $detalle] = isset($calculos['oidos'][$oido]) ? $valor($calculos['oidos'][$oido]) : ['—', null])
                            <td class="px-2 py-2">
                                <span class="font-semibold tabular-nums">{{ $texto }}</span>
                                @if ($detalle)
                                    <span class="block text-xs text-zinc-600 dark:text-zinc-300">{{ $detalle }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if (! $editable && $calculos === null)
        <flux:text class="text-sm">Sin cálculos.</flux:text>
    @endif
</div>
