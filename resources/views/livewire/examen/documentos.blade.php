{{-- Los PDF de una historia cerrada (HC-F5-01). Se generan en cola: mientras falte alguno, la pantalla pregunta sola. --}}
<section @if ($documentosPendientes !== []) wire:poll.5s @endif class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
    <flux:heading size="lg" level="2">Documentos</flux:heading>

    @foreach (\App\Enums\TipoDocumentoExamen::cases() as $tipo)
        @php($versiones = $examen->documentos->where('tipo', $tipo)->values())
        @continue($tipo === \App\Enums\TipoDocumentoExamen::Certificado && ! $llevaCertificado)
        <div wire:key="documento-{{ $tipo->value }}" class="flex flex-col gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $tipo->etiqueta() }}</p>
                    <flux:text class="text-sm">{{ $tipo === \App\Enums\TipoDocumentoExamen::Historia ? 'Reservada: solo para el trabajador y el archivo.' : 'Sin antecedentes, respuestas ni diagnósticos.' }}</flux:text>
                </div>
                @if ($versiones->isNotEmpty())
                    <flux:button size="sm" icon="document-arrow-down" :href="route('hc.documento', $versiones->first())" target="_blank" aria-label="Abrir el PDF: {{ $tipo->etiqueta() }}">Abrir PDF</flux:button>
                @endif
            </div>
            @if (in_array($tipo, $documentosPendientes, true))
                <flux:text class="text-sm" role="status">{{ $versiones->isEmpty() ? 'Se está generando.' : 'Se está generando la versión con la última nota.' }}</flux:text>
            @endif
            @php($descarga = $versiones->flatMap->descargas->sortByDesc('descargado_en')->first())
            @if ($descarga)
                <flux:text class="text-sm">Última descarga de la empresa: {{ $descarga->descargado_en->timezone(config('app.timezone'))->format('d/m/Y H:i') }}, {{ $descarga->usuario->name }} (versión {{ $versiones->firstWhere('id', $descarga->documento_id)?->version }}).</flux:text>
            @endif
            @if ($versiones->first()?->es_borrador)
                <flux:text class="text-sm">Salió marcado «Sin validez»: la plantilla, los cortes o los datos de la IPS todavía son de prueba.</flux:text>
            @endif
            @if ($versiones->count() > 1)
                <details class="text-sm">
                    <summary class="cursor-pointer py-1 font-medium">Versiones anteriores</summary>
                    <ul class="flex flex-col gap-1 py-1">
                        @foreach ($versiones->skip(1) as $anterior)
                            <li wire:key="documento-anterior-{{ $anterior->id }}"><a class="underline" target="_blank" href="{{ route('hc.documento', $anterior) }}">Versión {{ $anterior->version }}, {{ $anterior->generado_en->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</a></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endforeach

    @unless ($llevaCertificado)
        <flux:text class="text-sm">Esta historia se hizo con una versión de la plantilla anterior al certificado de la empresa.</flux:text>
    @endunless
    @if ($documentosPendientes !== [])
        <div><flux:button size="sm" variant="ghost" wire:click="generarDocumentos">¿Tarda mucho? Volver a intentar</flux:button></div>
    @endif
</section>
