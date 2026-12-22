{{-- Última sección: lo que falta, el resumen y el cierre. --}}
@if ($porResponder > 0)
    <section class="flex flex-col gap-4 rounded-xl bg-amber-50 p-6 text-amber-900 dark:bg-amber-950 dark:text-amber-100">
        <h2 class="text-lg font-semibold">{{ $porResponder === 1 ? 'Falta 1 dato para poder cerrar' : "Faltan {$porResponder} datos para poder cerrar" }}</h2>
        @foreach (array_filter($pendientes) as $clave => $mensajes)
            <div wire:key="faltan-{{ $clave }}" class="flex flex-col gap-1">
                <button type="button" x-on:click="irA('{{ $clave }}')" class="min-h-11 self-start text-start text-sm font-semibold underline">{{ $titulos[$clave] }}</button>
                <ul class="list-disc ps-5 text-sm">
                    @foreach (array_unique($mensajes) as $dato => $mensaje)
                        <li><button type="button" x-on:click="irA('{{ $clave }}', '{{ $dato }}')" class="min-h-8 text-start underline-offset-2 hover:underline focus-visible:underline">{{ $mensaje }}</button></li>
                    @endforeach
                </ul>
            </div>
        @endforeach
        <p class="text-sm">Toque un renglón para ir directo a ese dato.</p>
        <p class="text-sm">¿No tiene algún dato a mano? Pulse «Guardar y seguir después»: la historia queda en proceso y la completa cuando lo tenga.</p>
    </section>
@else
    <flux:callout variant="success" icon="check-circle" heading="La historia está completa." />
@endif

@include('livewire.examen.respuestas', ['plantilla' => $this->plantilla])

@if ($porResponder === 0)
    <section class="flex flex-col items-start gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg" level="2">Cerrar la historia</flux:heading>
        <flux:text>
            Firma: <strong>{{ $this->examen->profesional?->usuario->name }}</strong>, {{ $this->examen->profesional?->especialidad }}, registro {{ $this->examen->profesional?->registro_profesional }}.
            Al cerrarla, nadie podrá modificarla. Las correcciones se harán con notas aclaratorias.
        </flux:text>
        <flux:modal.trigger name="cerrar-historia">
            <flux:button variant="primary">Cerrar historia</flux:button>
        </flux:modal.trigger>
    </section>

    <flux:modal name="cerrar-historia" class="w-full max-w-lg">
        <div class="flex flex-col gap-5">
            <flux:heading size="lg">¿Cerrar la historia de {{ $this->examen->orden->paciente->nombre_completo }}?</flux:heading>
            <flux:text>{{ $this->examen->tipoExamen->nombre }}, orden {{ $this->examen->orden->numero }}. Después de cerrarla no se puede modificar ni volver a abrir.</flux:text>
            <flux:error name="examen" />
            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close><flux:button>Seguir revisando</flux:button></flux:modal.close>
                <flux:button variant="primary" x-on:click="llamar('cerrar')">Cerrar historia</flux:button>
            </div>
        </div>
    </flux:modal>
@endif
