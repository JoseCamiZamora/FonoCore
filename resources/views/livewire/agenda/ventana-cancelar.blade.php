{{-- Ventana para cancelar una cita (App\Livewire\Agenda\CancelaCitas). --}}
<flux:modal wire:model="mostrarCancelar" class="w-full max-w-xl">
    @if ($this->cancelando)
        <form wire:submit="cancelarCita" class="flex flex-col gap-6">
            <div>
                <flux:heading size="lg">Cancelar cita</flux:heading>
                <flux:subheading>
                    {{ $this->cancelando->orden->paciente->nombre_completo }} · {{ $this->cancelando->cuando() }} · {{ $this->cancelando->examenes->map(fn ($e) => $e->tipoExamen->nombre)->join(', ', ' y ') }}
                </flux:subheading>
            </div>

            <flux:error name="cita" />

            <flux:radio.group wire:model="destino" label="¿Qué pasa con los exámenes?">
                <flux:radio value="aplazado" label="Se harán otro día" description="Quedan Aplazados hasta que les ponga una fecha nueva." />
                <flux:radio value="cancelado" label="Ya no se harán" description="Quedan Cancelados. No se puede deshacer: para hacerlos habría que crear otra orden." />
            </flux:radio.group>

            <flux:textarea wire:model="motivo" label="Motivo" rows="2" maxlength="500" required placeholder="Por ejemplo, el trabajador avisó que no puede venir" />

            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close><flux:button>Volver</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Cancelar cita</flux:button>
            </div>
        </form>
    @endif
</flux:modal>
