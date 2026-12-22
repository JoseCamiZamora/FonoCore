{{-- Lo que sigue, justo después de cerrar una historia (HC-F5-08). Nada se abre solo. --}}
@php($principal = $queSigue['misma'] ?? $queSigue['proxima'])
@php($despues = $queSigue['misma'] ? $queSigue['proxima'] : null)
<section aria-label="Qué sigue" class="flex flex-col gap-4 rounded-xl border border-accent/40 bg-accent/5 p-6">
    @if ($principal)
        @php($cita = $principal['cita'])
        @php($paso = $principal['paso'])
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <div class="min-w-0 flex-1 basis-80">
                <flux:text class="text-sm">{{ $queSigue['misma'] ? 'Sigue en esta misma cita' : 'Sigue, a las '.$cita->inicio->format('H:i') }}</flux:text>
                <flux:heading size="lg" level="2">
                    {{ $queSigue['misma'] ? \App\Support\Agenda\QueSigue::examenesQueFaltan($cita).' de '.$cita->orden->paciente->nombre_completo : $cita->orden->paciente->nombre_completo }}
                </flux:heading>
                @unless ($queSigue['misma'])
                    <flux:text class="text-sm">{{ \App\Support\Agenda\QueSigue::examenesQueFaltan($cita) }}</flux:text>
                @endunless
                @unless ($cita->orden->tieneConsentimiento())
                    <p class="text-sm font-medium text-amber-800 dark:text-amber-300">Falta la firma del consentimiento. Sin ella no se puede abrir la historia.</p>
                @endunless
            </div>
            @if ($paso && $paso['ruta'])
                <flux:button variant="primary" :href="$paso['ruta']" wire:navigate>{{ $paso['texto'] }}</flux:button>
            @elseif ($paso)
                <flux:button variant="primary" wire:click="abrirHistoria({{ $cita->id }}, {{ $paso['examen'] }})">{{ $paso['texto'] }}</flux:button>
            @endif
        </div>
        <flux:error name="examen" />
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-accent/20 pt-4">
            @if ($despues)
                <div class="min-w-0 flex-1 basis-80">
                    <flux:text class="text-sm">Después, a las {{ $despues['cita']->inicio->format('H:i') }}</flux:text>
                    <p class="font-semibold">{{ $despues['cita']->orden->paciente->nombre_completo }} · {{ \App\Support\Agenda\QueSigue::examenesQueFaltan($despues['cita']) }}</p>
                </div>
            @endif
            <flux:button :href="route('agenda.index')" wire:navigate>Ver mi agenda</flux:button>
        </div>
    @else
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <div>
                <flux:heading size="lg" level="2">No quedan más citas hoy</flux:heading>
                @if ($queSigue['sinCerrar'] > 0)
                    <flux:text class="text-sm">Tiene {{ $queSigue['sinCerrar'] === 1 ? '1 historia sin cerrar' : $queSigue['sinCerrar'].' historias sin cerrar' }}.</flux:text>
                @endif
            </div>
            @if ($queSigue['sinCerrar'] > 0)
                <flux:button :href="route('agenda.pendientes', ['pestana' => 'en_proceso'])" wire:navigate>Ver las historias sin cerrar</flux:button>
            @else
                <flux:button :href="route('agenda.index')" wire:navigate>Ver mi agenda</flux:button>
            @endif
        </div>
    @endif
</section>
