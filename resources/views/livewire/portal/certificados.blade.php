<div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
    <div>
        @if ($this->empresa)
            <flux:text class="text-sm">{{ $this->empresa->razon_social }} · NIT {{ $this->empresa->nit }}</flux:text>
        @endif
        <flux:heading size="xl" level="1">Certificados de sus trabajadores</flux:heading>
        <flux:subheading>Busque a un trabajador por su documento completo, o descargue juntos los certificados de un periodo. Aparecen los de los exámenes que contrató su empresa.</flux:subheading>
    </div>

    @if (! $this->empresa)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Su usuario no está ligado a una empresa. Comuníquese con el administrador." />
    @else
        <form wire:submit="buscar" class="flex flex-col gap-2 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-1 basis-64">
                    <flux:field>
                        <flux:label>Número de documento</flux:label>
                        <flux:input wire:model="documento" autocomplete="off" maxlength="40" required />
                    </flux:field>
                </div>
                <flux:button type="submit" variant="primary" icon="magnifying-glass">Buscar</flux:button>
            </div>
            <flux:error name="documento" />
        </form>

        <div role="status" class="flex flex-col gap-6">
            @foreach ($this->trabajadores as $certificados)
                @php($paciente = $certificados->first()->examen->orden->paciente)
                <section wire:key="trabajador-{{ $paciente->id }}" class="flex flex-col rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading size="lg" level="2">{{ $paciente->nombre_completo }}</flux:heading>
                    <flux:text class="mb-3 text-sm">{{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }} · {{ $certificados->count() === 1 ? '1 certificado' : $certificados->count().' certificados' }}</flux:text>
                    <ul class="flex flex-col">
                        @foreach ($certificados as $certificado)
                            @php($examen = $certificado->examen)
                            @php($fecha = $examen->iniciado_en?->timezone(config('app.timezone'))->format('d/m/Y'))
                            <li wire:key="certificado-{{ $certificado->id }}" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-zinc-200 py-4 dark:border-zinc-700">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $examen->tipoExamen->nombre }}</p>
                                    <flux:text class="text-sm">{{ $examen->orden->tipoEvaluacion->nombre }} · Examen del {{ $fecha }} · Orden {{ $examen->orden->numero }}</flux:text>
                                    @if ($certificado->version > 1)
                                        <flux:text class="text-sm font-semibold">Corregido el {{ $certificado->generado_en->timezone(config('app.timezone'))->format('d/m/Y') }}. Si ya lo había descargado, reemplácelo por este.</flux:text>
                                    @endif
                                    @if ($certificado->es_borrador)
                                        <flux:text class="text-sm">Documento de prueba, sin validez.</flux:text>
                                    @endif
                                </div>
                                <flux:button size="sm" icon="arrow-down-tray" :href="route('portal.certificado', $certificado)" aria-label="Descargar el certificado: {{ $examen->tipoExamen->nombre }}, {{ $fecha }}">Descargar PDF</flux:button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach

            @if ($buscado !== null && $this->trabajadores->isEmpty())
                <section class="flex flex-col gap-1 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading size="lg" level="2">No hay certificados para ese documento</flux:heading>
                    <flux:text>Revise el número. Si el examen es reciente, el certificado aparece cuando la profesional cierra la historia. Aquí solo salen los exámenes que contrató su empresa.</flux:text>
                </section>
            @endif
        </div>

        <livewire:portal.descargar-varios />

        <flux:text class="text-sm">El certificado muestra el resultado, las restricciones, las recomendaciones y las remisiones. La historia clínica es reservada y solo se entrega al trabajador. Cada descarga queda registrada.</flux:text>
    @endif
</div>
