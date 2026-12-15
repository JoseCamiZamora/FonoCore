{{-- Ventana para cancelar exámenes sin cita vigente (App\Livewire\Agenda\CancelaExamenes). --}}
<flux:modal wire:model="mostrarCancelarExamenes" class="w-full max-w-xl">
    @if ($this->cancelables->isNotEmpty())
        @php($ordenPorCancelar = $this->cancelables->first()->orden)
        <form wire:submit="cancelarExamenes" class="flex flex-col gap-6">
            <div>
                <flux:heading size="lg">Cancelar examen</flux:heading>
                <flux:subheading>{{ $ordenPorCancelar->paciente->nombre_completo }} · Orden {{ $ordenPorCancelar->numero }}</flux:subheading>
            </div>

            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-medium">¿Cuáles ya no se harán?</legend>
                @foreach ($this->cancelables as $examen)
                    <flux:checkbox wire:key="cancelable-{{ $examen->id }}" wire:model="examenesPorCancelar" :value="$examen->id" :label="$examen->tipoExamen->nombre.' · '.$examen->estado->etiqueta()" />
                @endforeach
                <flux:error name="examenes" />
            </fieldset>

            <div class="flex flex-col gap-2">
                <flux:textarea wire:model="motivoExamenes" label="Motivo" rows="2" maxlength="500" required placeholder="Por ejemplo, la orden se creó por error" />
                <flux:error name="motivo" />
            </div>

            <flux:text class="text-sm">No se puede deshacer: para hacerlos habría que crear otra orden.</flux:text>

            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close><flux:button>Volver</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Cancelar examen</flux:button>
            </div>
        </form>
    @endif
</flux:modal>
