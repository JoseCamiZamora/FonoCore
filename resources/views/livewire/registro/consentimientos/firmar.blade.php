{{-- Los textos vigentes, la aceptación y el recuadro de firma. Recibe $cubreOrdenes. --}}
@if ($faltanTextos)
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
        </section>
    @endforeach

    @can('create', \App\Models\Consentimiento::class)
        <section aria-labelledby="titulo-firma" x-data="firmaEnPantalla" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading size="lg" level="2" id="titulo-firma">Firma</flux:heading>
            <div class="flex flex-col text-sm">
                <span class="text-zinc-600 dark:text-zinc-300">Firma el {{ $this->firmante['rol']->etiqueta() }}</span>
                <span class="font-semibold">{{ $this->firmante['nombre'] }} · {{ $this->firmante['documento'] }}</span>
            </div>

            {{-- Una casilla acepta los dos textos; cada uno se guarda aparte, con su versión. --}}
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
                <input
                    type="checkbox"
                    class="size-5 shrink-0 accent-[var(--color-accent)]"
                    x-bind:checked="$wire.aceptados.consentimiento_examen && $wire.aceptados.autorizacion_datos"
                    x-on:change="$wire.aceptados.consentimiento_examen = $wire.aceptados.autorizacion_datos = $event.target.checked"
                />
                He leído y acepto el consentimiento informado, y autorizo el tratamiento de mis datos personales.
            </label>
            <flux:error name="aceptados.consentimiento_examen" />
            <flux:error name="aceptados.autorizacion_datos" />
            @if ($cubreOrdenes)
                <flux:text class="text-sm">Con esta firma quedan cubiertas también sus próximas órdenes. Solo volverá a firmar si cambia el texto.</flux:text>
            @endif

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
            <flux:text class="text-xs">El botón se activa con la casilla marcada y la firma dibujada. Una vez registrada, no se puede cambiar.</flux:text>
        </section>
    @else
        <flux:callout icon="information-circle" heading="El consentimiento está pendiente. Lo registra quien puede registrar pacientes." />
    @endcan
@endif
