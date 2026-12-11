<div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
    <flux:link :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate>← Volver a la ficha del paciente</flux:link>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">Consentimiento de la orden {{ $orden->numero }}</flux:heading>
            <flux:subheading>
                {{ $paciente->nombre_completo }} · {{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }}
                @if ($paciente->edad() !== null)
                    · {{ $paciente->edad() }} años
                @endif
            </flux:subheading>
        </div>
        @unless ($firmado)
            <flux:link :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate>Firmar después</flux:link>
        @endunless
    </div>

    @if ($firmado)
        {{-- Solo lectura: lo firmado no se edita. --}}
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
                    <img src="{{ route('archivos.consentimiento.firma', $orden) }}" alt="Firma de {{ $primero->firmante_nombre }}" class="max-h-36 max-w-full" />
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

        <flux:text class="text-sm">Solo lectura: lo firmado no se edita. Cada registro queda en la auditoría.</flux:text>
    @elseif ($faltanTextos)
        <flux:callout variant="danger" icon="exclamation-triangle" heading="No hay textos legales publicados. Avise al administrador (php artisan db:seed)." />
    @else
        @if ($hayBorrador)
            <flux:callout variant="warning" icon="exclamation-triangle">
                <flux:callout.heading>Texto de prueba (borrador)</flux:callout.heading>
                <flux:callout.text>
                    Falta el texto aprobado por el asesor legal. No lo use con pacientes reales.
                    @unless ($borradorPermitido)
                        En este entorno no se puede firmar un borrador.
                    @endunless
                </flux:callout.text>
            </flux:callout>
        @endif

        @error('orden')
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
        @enderror

        @foreach ($this->textos as $texto)
            <section wire:key="texto-{{ $texto->id }}" aria-labelledby="texto-{{ $texto->id }}" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <flux:heading size="lg" level="2" id="texto-{{ $texto->id }}">{{ $texto->titulo }}</flux:heading>
                    <flux:text class="text-xs">Versión {{ $texto->version }}{{ $texto->es_borrador ? ' · borrador' : '' }}</flux:text>
                </div>
                <div tabindex="0" aria-label="Texto: {{ $texto->titulo }}" class="flex max-h-48 flex-col gap-2 overflow-y-auto rounded-lg border border-zinc-100 bg-zinc-50 px-4 py-3 text-sm leading-relaxed dark:border-zinc-700 dark:bg-zinc-800">
                    @foreach ($texto->parrafos() as $parrafo)
                        <p>{{ $parrafo }}</p>
                    @endforeach
                </div>
                @can('create', \App\Models\Consentimiento::class)
                    <flux:checkbox wire:model="aceptados.{{ $texto->tipo->value }}" :label="$texto->tipo->aceptacion()" />
                    <flux:error name="aceptados.{{ $texto->tipo->value }}" />
                @endcan
            </section>
        @endforeach

        @can('create', \App\Models\Consentimiento::class)
            <section aria-labelledby="titulo-firma" x-data="firmaEnPantalla" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" level="2" id="titulo-firma">Firma</flux:heading>
                <div class="flex flex-col text-sm">
                    <span class="text-zinc-600 dark:text-zinc-300">Firma el {{ $this->firmante['rol']->etiqueta() }}</span>
                    <span class="font-semibold">{{ $this->firmante['nombre'] }} · {{ $this->firmante['documento'] }}</span>
                </div>

                <div wire:ignore class="relative h-52 rounded-lg border-2 border-dashed border-zinc-300 bg-white dark:border-zinc-600">
                    <canvas x-ref="lienzo" class="absolute inset-0 h-full w-full touch-none" role="img" aria-label="Recuadro para firmar con el mouse, el dedo o un lápiz"></canvas>
                    <span x-show="vacia" class="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-zinc-500">Firme aquí</span>
                    <div class="pointer-events-none absolute inset-x-6 bottom-9 border-b border-zinc-300"></div>
                </div>
                <flux:error name="firma" />

                <div class="flex flex-wrap justify-between gap-3">
                    <flux:button x-on:click="borrar()" x-bind:disabled="vacia">Borrar firma</flux:button>
                    <flux:button
                        variant="primary"
                        x-on:click="$wire.registrar(png())"
                        x-bind:disabled="vacia || ! ($wire.aceptados.consentimiento_examen && $wire.aceptados.autorizacion_datos)"
                        wire:loading.attr="disabled"
                        wire:target="registrar"
                    >Registrar firma</flux:button>
                </div>
                <flux:text class="text-xs">El botón se activa con las dos casillas marcadas y la firma dibujada. Una vez registrada, no se puede cambiar.</flux:text>
            </section>
        @else
            <flux:callout icon="information-circle" heading="El consentimiento está pendiente. Lo registra el Registrador." />
        @endcan
    @endif
</div>
