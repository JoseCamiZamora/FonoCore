{{-- Cabecera del perfil del paciente (decisión del 21 dic 2026): foto, datos principales y avisos rápidos. --}}
@php($paciente = $form->paciente)
<section aria-label="Datos del paciente" class="flex flex-wrap items-start gap-6 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
    @if ($paciente->foto_ruta)
        <img src="{{ route('archivos.paciente.foto', $paciente) }}" alt="Foto de {{ $paciente->nombre_completo }}" class="h-40 w-32 shrink-0 rounded-lg object-cover">
    @else
        <div class="flex h-40 w-32 shrink-0 flex-col items-center justify-center gap-1 rounded-lg bg-amber-50 text-center text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
            <flux:icon.user class="size-10" />
            Sin foto
        </div>
    @endif

    <div class="flex min-w-0 flex-[1_1_22rem] flex-col gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ $paciente->nombre_completo }}</flux:heading>
            <flux:subheading>
                {{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }}
                @if ($paciente->edad() !== null) · {{ $paciente->edad() }} años @endif
                @if ($paciente->sexo) · {{ $paciente->sexo->nombre }} @endif
                @if ($paciente->municipio) · {{ $paciente->municipio->nombre }}@if ($paciente->zona), {{ mb_strtolower($paciente->zona->etiqueta()) }}@endif @endif
            </flux:subheading>
        </div>

        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-xs text-zinc-600 dark:text-zinc-300">Empresa actual</dt>
                <dd class="font-semibold">{{ $paciente->es_independiente ? 'Independiente' : ($paciente->empresa->razon_social ?? '—') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-zinc-600 dark:text-zinc-300">EPS</dt>
                <dd class="font-semibold">{{ $paciente->eps->nombre ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-zinc-600 dark:text-zinc-300">Teléfono</dt>
                <dd class="font-semibold">{{ $paciente->telefono ?: '—' }}</dd>
            </div>
        </dl>

        <div class="flex flex-wrap items-center gap-2">
            @if (! $paciente->registro_completo)
                <flux:badge color="amber" icon="exclamation-triangle">Registro incompleto</flux:badge>
            @endif
            @if ($paciente->puedeFirmar())
                @if ($firmadoEn)
                    <a href="{{ route('pacientes.firma', $paciente) }}" wire:navigate><flux:badge color="green">Firmó el {{ $firmadoEn->timezone(config('app.timezone'))->format('d/m/Y') }}</flux:badge></a>
                @else
                    <flux:badge color="amber">Firma pendiente</flux:badge>
                @endif
            @endif
            @can('verClinico', new \App\Models\Examen)
                @if ($base = \App\Models\AudiometriaBase::vigenteDe($paciente->id))
                    <flux:badge color="teal">Audiometría base · {{ $base->vigente_desde->timezone(config('app.timezone'))->format('d/m/Y') }}</flux:badge>
                @endif
            @endcan
            @if ($porAgendar > 0)
                <flux:badge color="amber">{{ $porAgendar === 1 ? '1 examen sin cita' : $porAgendar.' exámenes sin cita' }}</flux:badge>
            @endif
        </div>
    </div>

    <div class="flex flex-col gap-2">
        @can('create', \App\Models\Orden::class)
            @if ($paciente->registro_completo)
                <flux:button variant="primary" icon="plus" :href="route('pacientes.ordenes.crear', $paciente)" wire:navigate>Nueva orden</flux:button>
            @else
                <flux:button variant="primary" icon="plus" disabled aria-describedby="motivo-sin-orden">Nueva orden</flux:button>
                <span id="motivo-sin-orden" class="max-w-48 text-sm text-zinc-600 dark:text-zinc-300">Complete el registro para poder crearle una orden.</span>
            @endif
        @endcan
        @if ($paciente->puedeFirmar() && ! $firmadoEn)
            @can('create', \App\Models\Consentimiento::class)
                <flux:button icon="pencil" :href="route('pacientes.firma', $paciente)" wire:navigate>Firma del paciente</flux:button>
            @endcan
        @endif
        @if ($seccion !== 'datos')
            <flux:button icon="pencil-square" wire:click="$set('seccion', 'datos')">Editar datos</flux:button>
        @endif
    </div>
</section>
