<div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
    <flux:link :href="route('pacientes.index')" wire:navigate>← Volver a pacientes</flux:link>

    <div>
        <flux:heading size="xl" level="1">Importar pacientes desde Excel</flux:heading>
        <flux:subheading>Para las listas de empleados que envían las empresas. Quedan como registro incompleto hasta tomarles la foto en la sede.</flux:subheading>
    </div>

    <section aria-labelledby="paso-plantilla" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg" level="2" id="paso-plantilla">1. Descargue la plantilla</flux:heading>
        <flux:text>
            Trae las columnas, una hoja de instrucciones y listas desplegables con los valores válidos. Solo son obligatorios
            el tipo y número de documento, el primer nombre y el primer apellido.
        </flux:text>
        <div>
            <flux:button icon="arrow-down-tray" :href="route('pacientes.importar.plantilla')">Descargar plantilla (.xlsx)</flux:button>
        </div>
    </section>

    <form wire:submit="importar" aria-labelledby="paso-archivo" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg" level="2" id="paso-archivo">2. Elija la empresa y suba el archivo</flux:heading>

        <div class="flex flex-col gap-1">
            <livewire:registro.empresas.selector-empresa wire:model="empresaId" etiqueta="Empresa de los empleados" :key="'empresa-importacion'" />
            <flux:text class="text-sm">Todos los pacientes del archivo quedan con esta empresa como empresa actual.</flux:text>
            <flux:error name="empresaId" />
        </div>

        <div class="flex flex-col gap-1">
            <label for="archivo-excel" class="text-sm font-medium text-zinc-800 dark:text-white">Archivo de Excel</label>
            <input id="archivo-excel" type="file" wire:model="archivo" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="min-h-11 rounded-lg border border-dashed border-zinc-300 px-3 py-2 text-sm dark:border-zinc-600" />
            <div wire:loading wire:target="archivo" class="text-sm text-zinc-600 dark:text-zinc-300">Subiendo archivo…</div>
            <flux:text class="text-sm">.xlsx de hasta {{ intdiv((int) config('registro.importacion_max_kb'), 1024) }} MB y {{ number_format((int) config('registro.importacion_max_filas'), 0, ',', '.') }} filas.</flux:text>
            <flux:error name="archivo" />
        </div>

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="importar,archivo">Importar</flux:button>
        </div>
    </form>

    @if ($this->importacion)
        @php($importacion = $this->importacion)
        <section
            aria-labelledby="titulo-resultado"
            class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900"
            @if ($importacion->estado->enCurso()) wire:poll.2s @endif
        >
            <flux:heading size="lg" level="2" id="titulo-resultado">
                {{ $importacion->estado->enCurso() ? 'Importando' : 'Resultado de' }} «{{ $importacion->nombre_archivo }}»
            </flux:heading>
            <flux:text class="text-sm">
                {{ $importacion->empresa->razon_social }} · {{ $importacion->created_at->timezone(config('app.timezone'))->format('d/m/Y h:i a') }}
            </flux:text>

            @if ($importacion->estado->enCurso())
                <div role="status" class="flex flex-col gap-2">
                    <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                        <div class="h-full bg-accent transition-all" style="width: {{ $importacion->porcentaje() }}%"></div>
                    </div>
                    <flux:text class="text-sm">
                        @if ($importacion->total_filas > 0)
                            Fila {{ $importacion->procesadas }} de {{ $importacion->total_filas }}.
                        @else
                            {{ $importacion->estado->etiqueta() }}…
                        @endif
                        Puede seguir trabajando; esta pantalla se actualiza sola.
                    </flux:text>
                </div>
            @elseif ($importacion->estado === \App\Enums\EstadoImportacion::Fallida)
                <flux:callout variant="danger" icon="exclamation-triangle" heading="No se importó ningún paciente" :text="$importacion->error" />
            @else
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="flex flex-col rounded-lg bg-green-50 px-4 py-3 text-green-900 dark:bg-green-950 dark:text-green-100">
                        <span class="text-2xl font-bold tabular-nums">{{ $importacion->creados }}</span>
                        <span class="text-sm">creados (registro incompleto)</span>
                    </div>
                    <div class="flex flex-col rounded-lg bg-zinc-100 px-4 py-3 dark:bg-zinc-800">
                        <span class="text-2xl font-bold tabular-nums">{{ $importacion->actualizados }}</span>
                        <span class="text-sm">ya existían: empresa actualizada</span>
                    </div>
                    <div class="flex flex-col rounded-lg bg-amber-50 px-4 py-3 text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                        <span class="text-2xl font-bold tabular-nums">{{ $importacion->rechazados }}</span>
                        <span class="text-sm">rechazados</span>
                    </div>
                </div>

                @if ($importacion->rechazos !== [])
                    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                        <table class="w-full min-w-[36rem] text-sm">
                            <caption class="px-4 py-3 text-start font-semibold">Filas rechazadas</caption>
                            <thead>
                                <tr class="text-xs uppercase tracking-wide text-zinc-600 dark:text-zinc-300">
                                    <th scope="col" class="px-4 py-2 text-start font-semibold">Fila</th>
                                    <th scope="col" class="px-4 py-2 text-start font-semibold">Documento</th>
                                    <th scope="col" class="px-4 py-2 text-start font-semibold">Motivo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach (array_slice($importacion->rechazos, 0, 50) as $rechazo)
                                    <tr wire:key="rechazo-{{ $rechazo['fila'] }}">
                                        <td class="px-4 py-2 tabular-nums">{{ $rechazo['fila'] }}</td>
                                        <td class="px-4 py-2">{{ $rechazo['documento'] }}</td>
                                        <td class="px-4 py-2">{{ implode(' ', $rechazo['motivos']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if (count($importacion->rechazos) > 50)
                            <flux:text class="px-4 py-2 text-sm">Se muestran 50 de {{ count($importacion->rechazos) }}. Descargue el reporte para verlos todos.</flux:text>
                        @endif
                    </div>
                @endif

                <div class="flex flex-wrap justify-between gap-3">
                    @if ($importacion->rechazos !== [])
                        <flux:button icon="arrow-down-tray" :href="route('pacientes.importaciones.rechazos', $importacion)">Descargar rechazos (.xlsx)</flux:button>
                    @else
                        <span></span>
                    @endif
                    <flux:button variant="primary" :href="route('pacientes.index', ['incompletos' => 1])" wire:navigate>Ver registros incompletos</flux:button>
                </div>
            @endif
        </section>
    @endif
</div>
