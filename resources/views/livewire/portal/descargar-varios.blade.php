<form wire:submit="{{ $confirmando ? 'descargar' : 'pedir' }}" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
    <div>
        <flux:heading size="lg" level="2">Descargar varios</flux:heading>
        <flux:text class="text-sm">Recibe un archivo ZIP con un PDF por certificado. El periodo puede ser de hasta {{ config('portal.meses_por_descarga') }} meses.</flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <flux:field>
            <flux:label>Exámenes desde</flux:label>
            <flux:input type="date" wire:model.live.debounce.500ms="desde" required />
            <flux:error name="desde" />
        </flux:field>
        <flux:field>
            <flux:label>Hasta</flux:label>
            <flux:input type="date" wire:model.live.debounce.500ms="hasta" required />
            <flux:error name="hasta" />
        </flux:field>
        <flux:field>
            <flux:label>Examen</flux:label>
            <flux:select wire:model.live="examen">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($tiposExamen as $tipo)
                    <flux:select.option value="{{ $tipo->id }}">{{ $tipo->nombre }}</flux:select.option>
                @endforeach
            </flux:select>
        </flux:field>
    </div>

    <flux:field variant="inline">
        <flux:checkbox wire:model.live="nuevos" />
        <flux:label>Solo los que no he descargado</flux:label>
        <flux:description>Cuenta las descargas de todos los usuarios de su empresa. Incluye los corregidos después de la última.</flux:description>
    </flux:field>

    @if ($entregados !== null)
        <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-accent/10 p-4">
            <div>
                <p class="font-semibold">Descarga en camino</p>
                <flux:text class="text-sm">{{ $entregados === 1 ? '1 certificado' : $entregados.' certificados' }}. Si son muchos, puede tardar unos segundos.</flux:text>
            </div>
            <flux:button type="button" wire:click="volver">Hacer otra descarga</flux:button>
        </div>
    @elseif ($this->conteo !== null)
        @php(['total' => $total, 'corregidos' => $corregidos] = $this->conteo)
        @php($frase = match ($total) { 0 => 'No hay certificados en ese periodo.', 1 => 'Hay 1 certificado.', default => "Hay {$total} certificados." })

        @if ($confirmando)
            <div class="flex flex-col gap-3 rounded-lg bg-accent/10 p-4">
                <p class="text-sm"><strong>{{ $frase }}</strong> Escriba su contraseña para confirmar que es usted.</p>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-0 flex-1 basis-60">
                        <flux:field>
                            <flux:label>Contraseña</flux:label>
                            <flux:input type="password" wire:model="contrasena" autocomplete="current-password" required autofocus viewable />
                        </flux:field>
                    </div>
                    <flux:button type="button" wire:click="volver">Cancelar</flux:button>
                    <flux:button type="submit" variant="primary">Confirmar y descargar</flux:button>
                </div>
                <flux:error name="contrasena" />
            </div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                <div role="status">
                    <p class="font-semibold">{{ $frase }}</p>
                    <flux:text class="text-sm">
                        @if ($total > $this->maximo())
                            Cada descarga puede traer hasta {{ $this->maximo() }}. Acorte las fechas o elija un examen.
                        @elseif ($total === 0)
                            {{ $nuevos ? 'Pruebe otras fechas o quite la casilla para incluir los ya descargados.' : 'Pruebe otras fechas.' }}
                        @else
                            {{ $nuevos ? 'Sin descargar' : 'Incluye los que ya descargó' }}{{ match ($corregidos) { 0 => '.', 1 => ', 1 corregido.', default => ", {$corregidos} corregidos." } }}
                        @endif
                    </flux:text>
                </div>
                <flux:button type="submit" variant="primary" icon="arrow-down-tray" :disabled="$total === 0 || $total > $this->maximo()">Descargar ZIP</flux:button>
            </div>
        @endif
    @endif
</form>
