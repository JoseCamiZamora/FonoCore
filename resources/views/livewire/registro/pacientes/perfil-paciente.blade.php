<div>
    @if ($seccion === 'historial')
        <div class="flex flex-wrap items-start gap-6">
            {{-- Línea de tiempo, lo más reciente primero, agrupada por mes. --}}
            <section aria-labelledby="titulo-historial" class="min-w-0 flex-[999_1_32rem]">
                <flux:heading size="lg" level="2" id="titulo-historial" class="mb-2">Todo lo que ha pasado, lo más reciente primero</flux:heading>

                @php($mesAnterior = null)
                <ol class="flex flex-col">
                    @foreach ($eventos->take($mostrar) as $evento)
                        @php($fecha = $evento->fecha->timezone(config('app.timezone')))
                        @php($mes = $fecha->translatedFormat('F Y'))
                        @if ($mes !== $mesAnterior)
                            <li wire:key="mes-{{ $loop->index }}" class="pt-4 pb-1 text-xs font-bold tracking-wide text-zinc-600 uppercase dark:text-zinc-300" aria-hidden="true">{{ $mes }}</li>
                            @php($mesAnterior = $mes)
                        @endif
                        <li wire:key="evento-{{ $loop->index }}" class="flex gap-4 border-b border-zinc-100 py-3 dark:border-zinc-800">
                            <time datetime="{{ $fecha->toIso8601String() }}" class="w-20 shrink-0 text-sm tabular-nums text-zinc-600 dark:text-zinc-300">{{ $fecha->format('d/m/Y') }}<br>{{ $fecha->format('H:i') }}</time>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold">{{ $evento->titulo }}</p>
                                @if ($evento->detalle)
                                    <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $evento->detalle }}</p>
                                @endif
                                @if ($evento->enlaces !== [])
                                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach ($evento->enlaces as $enlace)
                                            @if ($enlace['nueva_pestana'])
                                                <flux:link :href="$enlace['url']" target="_blank" class="text-sm font-semibold">{{ $enlace['texto'] }}</flux:link>
                                            @else
                                                <flux:link :href="$enlace['url']" wire:navigate class="text-sm font-semibold">{{ $enlace['texto'] }}</flux:link>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>

                @if ($eventos->count() > $mostrar)
                    <flux:button variant="ghost" class="mt-3" wire:click="verMas">Ver más ({{ $eventos->count() - $mostrar }})</flux:button>
                @endif
            </section>

            <aside class="flex flex-[1_1_18rem] flex-col gap-4" aria-label="Pendiente y resumen">
                @php($porAgendar = $historial->porAgendar())
                @if ($porAgendar->isNotEmpty())
                    <section aria-labelledby="titulo-pendiente" class="rounded-xl border border-amber-300 bg-amber-50 p-5 dark:border-amber-700 dark:bg-amber-950/40">
                        <flux:heading level="2" id="titulo-pendiente" class="mb-2">Pendiente</flux:heading>
                        <ul class="flex flex-col gap-3 text-sm">
                            @foreach ($porAgendar->groupBy('orden_id') as $examenes)
                                @php($orden = $examenes->first()->orden)
                                <li wire:key="pendiente-{{ $orden->id }}" class="flex flex-col gap-2">
                                    <span>{{ $examenes->map(fn ($e) => $e->tipoExamen->nombre.' ('.mb_strtolower($e->estado->etiqueta()).')')->join(', ', ' y ') }} de la orden {{ $orden->numero }}, sin cita.</span>
                                    @can('create', \App\Models\Cita::class)
                                        <div><flux:button size="sm" variant="primary" :href="route('pacientes.ordenes.agendar', ['paciente' => $paciente, 'orden' => $orden])" wire:navigate>Agendar</flux:button></div>
                                    @endcan
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @php($proximas = $historial->proximasCitas())
                @if ($proximas->isNotEmpty())
                    <section aria-labelledby="titulo-proximas" class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                        <flux:heading level="2" id="titulo-proximas" class="mb-2">Próximas citas</flux:heading>
                        <ul class="flex flex-col gap-2 text-sm">
                            @foreach ($proximas as $cita)
                                <li wire:key="proxima-{{ $cita->id }}">
                                    <span class="font-semibold tabular-nums">{{ $cita->inicio->timezone(config('app.timezone'))->translatedFormat('D d/m/Y · H:i') }}</span><br>
                                    {{ $cita->examenes->where('estado', \App\Enums\EstadoExamen::Asignado)->map(fn ($e) => $e->tipoExamen->nombre)->join(', ', ' y ') }} · {{ $cita->profesional->usuario->name }}
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section aria-labelledby="titulo-resumen" class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                    <flux:heading level="2" id="titulo-resumen" class="mb-3">Resumen</flux:heading>
                    <dl class="grid grid-cols-2 gap-3">
                        @foreach ($historial->resumen() as $etiqueta => $cifra)
                            <div wire:key="resumen-{{ $loop->index }}" class="flex flex-col-reverse">
                                <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ $etiqueta }}</dt>
                                <dd class="text-2xl font-bold tabular-nums">{{ $cifra }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            </aside>
        </div>
    @elseif ($seccion === 'historias')
        @php($examenes = $historial->examenes())
        @php($veClinico = auth()->user()?->can('verClinico', new \App\Models\Examen) === true)
        @if ($examenes->isEmpty())
            <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-600">
                <flux:text>{{ $paciente->nombre_completo }} todavía no tiene exámenes.</flux:text>
            </div>
        @else
            <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <table class="w-full min-w-[48rem] text-sm">
                    <caption class="sr-only">Exámenes e historias clínicas de {{ $paciente->nombre_completo }}</caption>
                    <thead>
                        <tr class="text-xs tracking-wide text-zinc-600 uppercase dark:text-zinc-300">
                            <th scope="col" class="px-4 py-3 text-start font-semibold">Fecha</th>
                            <th scope="col" class="px-4 py-3 text-start font-semibold">Examen</th>
                            <th scope="col" class="px-4 py-3 text-start font-semibold">Orden</th>
                            <th scope="col" class="px-4 py-3 text-start font-semibold">Profesional</th>
                            <th scope="col" class="px-4 py-3 text-start font-semibold">Estado</th>
                            @if ($veClinico)
                                <th scope="col" class="px-4 py-3 text-start font-semibold">Resultado</th>
                                <th scope="col" class="px-4 py-3 text-start font-semibold">Historia y documentos</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($examenes as $examen)
                            @php($fecha = $examen->iniciado_en ?? $examen->cita?->inicio)
                            <tr wire:key="historia-{{ $examen->id }}">
                                <td class="px-4 py-3 tabular-nums">{{ $fecha ? $fecha->timezone(config('app.timezone'))->format('d/m/Y') : 'Sin cita' }}</td>
                                <td class="px-4 py-3">{{ $examen->tipoExamen->nombre }}</td>
                                <td class="px-4 py-3 tabular-nums">{{ $examen->orden->numero }}</td>
                                <td class="px-4 py-3">{{ $examen->profesional?->usuario->name ?? $examen->cita?->profesional?->usuario->name ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <flux:badge size="sm" :color="match ($examen->estado) { \App\Enums\EstadoExamen::Cerrado => 'green', \App\Enums\EstadoExamen::Aplazado, \App\Enums\EstadoExamen::NoSePresento => 'amber', default => 'zinc' }">{{ $examen->estado->etiqueta() }}</flux:badge>
                                </td>
                                @if ($veClinico)
                                    <td class="px-4 py-3">{{ $historial->resultado($examen) ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap items-center gap-3">
                                            <x-enlace-historia :examen="$examen" size="xs" />
                                            @foreach (\App\Enums\TipoDocumentoExamen::cases() as $tipo)
                                                @if ($documento = $historial->documento($examen, $tipo))
                                                    <flux:link :href="route('hc.documento', $documento)" target="_blank" class="text-sm">{{ $tipo === \App\Enums\TipoDocumentoExamen::Historia ? 'PDF' : 'Certificado' }}@if ($documento->version > 1) v{{ $documento->version }}@endif</flux:link>
                                                @endif
                                            @endforeach
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @unless ($veClinico)
                <flux:text class="mt-3 text-sm">El resultado y los documentos de cada historia solo los ve la profesional (reserva de la historia clínica).</flux:text>
            @endunless
        @endif
    @else
        {{-- Documentos: firmas para quien ve pacientes; los PDF de las historias, solo para quien ve lo clínico. --}}
        <div class="flex flex-col gap-6">
            <section aria-labelledby="titulo-firmas" class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
                <flux:heading size="lg" level="2" id="titulo-firmas">Firmas del consentimiento</flux:heading>
                @php($firma = $paciente->consentimientos()->orderByDesc('firmado_en')->first())
                @if ($firma)
                    <p class="text-sm">Firma del paciente, {{ $firma->firmado_en->timezone(config('app.timezone'))->format('d/m/Y H:i') }}. <flux:link :href="route('pacientes.firma', $paciente)" wire:navigate>Ver</flux:link></p>
                @else
                    <flux:text class="text-sm">El paciente todavía no ha firmado.</flux:text>
                @endif
                @foreach ($historial->ordenes() as $orden)
                    @if ($orden->consentimientos->whereNull('origen_id')->isNotEmpty())
                        <p wire:key="firma-orden-{{ $orden->id }}" class="text-sm">Firma en la orden {{ $orden->numero }} ({{ $orden->consentimientos->whereNull('origen_id')->first()->firmante->etiqueta() }}). <flux:link :href="route('pacientes.ordenes.consentimiento', ['paciente' => $paciente, 'orden' => $orden])" wire:navigate>Ver</flux:link></p>
                    @endif
                @endforeach
            </section>

            @can('viewAny', \App\Models\DocumentoExamen::class)
                <section aria-labelledby="titulo-pdf" class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
                    <flux:heading size="lg" level="2" id="titulo-pdf">PDF de las historias</flux:heading>
                    @php($conDocumentos = $historial->examenes()->filter(fn ($e) => $e->documentos->isNotEmpty()))
                    @forelse ($conDocumentos as $examen)
                        <div wire:key="pdf-{{ $examen->id }}" class="flex flex-col gap-1 border-t border-zinc-200 pt-3 first-of-type:border-t-0 first-of-type:pt-0 dark:border-zinc-700">
                            <p class="font-semibold">{{ $examen->tipoExamen->nombre }} · orden {{ $examen->orden->numero }} · {{ $examen->cerrado_en?->timezone(config('app.timezone'))->format('d/m/Y') }}</p>
                            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                @foreach ($examen->documentos->sortByDesc('version')->sortBy(fn ($d) => $d->tipo === \App\Enums\TipoDocumentoExamen::Historia ? 0 : 1) as $documento)
                                    <li wire:key="documento-{{ $documento->id }}"><flux:link :href="route('hc.documento', $documento)" target="_blank">{{ $documento->tipo->etiqueta() }} v{{ $documento->version }}</flux:link>@if ($documento->es_borrador) <span class="text-zinc-600 dark:text-zinc-300">(sin validez)</span>@endif</li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <flux:text class="text-sm">Todavía no hay historias cerradas con PDF.</flux:text>
                    @endforelse
                </section>
            @else
                <flux:text class="text-sm">Los PDF de las historias solo los ve la profesional (reserva de la historia clínica).</flux:text>
            @endcan
        </div>
    @endif
</div>
