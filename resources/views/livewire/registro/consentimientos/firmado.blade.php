{{-- Lo firmado, en solo lectura. Recibe $imagen: la ruta de la firma. --}}
@php($primero = $this->firmados->first())
<section aria-label="Datos de la firma" class="grid gap-x-6 gap-y-4 rounded-xl border border-zinc-200 bg-white p-6 text-sm sm:grid-cols-2 dark:border-zinc-700 dark:bg-zinc-900">
    <div class="flex flex-col">
        <span class="text-zinc-600 dark:text-zinc-300">Firmó</span>
        <span class="font-semibold">{{ $primero->firmante_nombre }} ({{ $primero->firmante->etiqueta() }}) · {{ $primero->firmante_documento }}</span>
    </div>
    <div class="flex flex-col">
        <span class="text-zinc-600 dark:text-zinc-300">Fecha y hora</span>
        <span class="font-semibold tabular-nums">{{ $primero->firmado_en->timezone(config('app.timezone'))->format('d/m/Y h:i a') }}</span>
    </div>
    <div class="flex flex-col">
        <span class="text-zinc-600 dark:text-zinc-300">Registró</span>
        <span class="font-semibold">{{ $primero->registrador->name }}</span>
    </div>
    <div class="flex flex-col">
        <span class="text-zinc-600 dark:text-zinc-300">Huella de la firma (SHA-256)</span>
        <span class="break-all font-mono text-xs">{{ $primero->firma_sha256 }}</span>
    </div>
    <div class="flex flex-col gap-2 sm:col-span-2">
        <span class="text-zinc-600 dark:text-zinc-300">Firma</span>
        <div class="flex h-40 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-white">
            <img src="{{ $imagen }}" alt="Firma de {{ $primero->firmante_nombre }}" class="max-h-36 max-w-full" />
        </div>
    </div>
</section>

@foreach ($this->firmados as $consentimiento)
    <section wire:key="firmado-{{ $consentimiento->id }}" aria-labelledby="firmado-{{ $consentimiento->id }}" class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <flux:heading size="lg" level="2" id="firmado-{{ $consentimiento->id }}">{{ $consentimiento->textoLegal->titulo }}</flux:heading>
            <flux:text class="text-xs">
                {{ $consentimiento->tipo === \App\Enums\TipoTextoLegal::AutorizacionDatos ? 'Autorizó' : 'Aceptó' }} la versión {{ $consentimiento->textoLegal->version }}{{ $consentimiento->textoLegal->es_borrador ? ' (borrador)' : '' }}
            </flux:text>
        </div>
        <details class="text-sm">
            <summary class="flex min-h-11 cursor-pointer items-center">Ver el texto firmado</summary>
            <div class="mt-2 flex flex-col gap-2 leading-relaxed">
                @foreach ($consentimiento->textoLegal->parrafos() as $parrafo)
                    <p>{{ $parrafo }}</p>
                @endforeach
            </div>
        </details>
    </section>
@endforeach

<flux:text class="text-sm">{{ $primero->origen_id !== null || $primero->paciente_id !== null ? 'El paciente firmó una vez y esa firma cubre sus órdenes. ' : '' }}Solo lectura: lo firmado no se edita. Cada registro queda en la auditoría.</flux:text>
