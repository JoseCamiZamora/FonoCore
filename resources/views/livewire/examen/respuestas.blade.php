{{--
    Respuestas en solo lectura, con la plantilla con la que se diligenció la historia. Los componentes propios
    (HC-F3-03) se pintan sin edición; en los campos con sugerencia se ve la sugerida si se eligió otra.
--}}
@foreach ($plantilla->secciones as $clave => $seccion)
    <section wire:key="lectura-{{ $clave }}" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg" level="2">{{ $seccion['titulo'] }}</flux:heading>
        @foreach ($seccion['bloques'] as $bloque)
            <div class="flex flex-col gap-2">
                @if ($bloque['titulo'])
                    <flux:heading level="3">{{ $bloque['titulo'] }}</flux:heading>
                @endif
                @if ($bloque['widget'])
                    @include('livewire.examen.widgets.'.$bloque['widget']->value, ['editable' => false])
                @endif
                <dl class="grid gap-x-8 sm:grid-cols-2">
                    @foreach ($bloque['campos'] as $campo)
                        @continue(! $campo->aplica($respuestas))
                        @php($filas = $campo->tipo === \App\Domain\Plantillas\TipoCampo::Filas ? (array) ($respuestas[$campo->clave] ?? []) : [])
                        @php($texto = $campo->texto($respuestas[$campo->clave] ?? null))
                        <div @class(['flex flex-wrap justify-between gap-x-4 border-t border-zinc-100 py-2 text-sm dark:border-zinc-800', 'sm:col-span-2' => $filas !== [] || mb_strlen((string) $texto) > 60])>
                            <dt class="text-zinc-600 dark:text-zinc-300">{{ $campo->etiqueta }}@if (in_array($campo->clave, $porConfirmarVigentes ?? $examen->por_confirmar ?? [], true)) <span class="font-semibold text-amber-800 dark:text-amber-300">(por confirmar)</span>@endif</dt>
                            @if ($filas !== [])
                                <dd class="w-full">
                                    <ul class="list-disc ps-5">
                                        @foreach ($filas as $fila)
                                            <li>{{ collect($campo->columnas)->map(fn ($c) => ($t = $c->texto($fila[$c->clave] ?? null)) === null ? null : "{$c->etiqueta}: {$t}")->filter()->join(' · ') }}</li>
                                        @endforeach
                                    </ul>
                                </dd>
                            @else
                                @php($sugerida = $campo->sugerencia ? ($sugeridas[$campo->sugerencia->value] ?? null) : null)
                                <dd @class(['min-w-0 break-words font-medium', 'text-amber-800 dark:text-amber-300' => ($respuestas[$campo->clave] ?? null) === 'positivo'])>
                                    <span class="whitespace-pre-line">{{ $texto ?? '—' }}</span>
                                    @if ($sugerida !== null && $sugerida !== ($respuestas[$campo->clave] ?? null))
                                        <span class="block text-xs font-normal text-zinc-600 dark:text-zinc-300">El sistema sugirió: {{ $campo->texto($sugerida) }}</span>
                                    @endif
                                </dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            </div>
        @endforeach
    </section>
@endforeach
