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
        @include('livewire.registro.consentimientos.firmado', ['imagen' => route('archivos.consentimiento.firma', $orden)])
    @else
        @include('livewire.registro.consentimientos.firmar', ['cubreOrdenes' => $this->cubreLasSiguientes])
    @endif
</div>
