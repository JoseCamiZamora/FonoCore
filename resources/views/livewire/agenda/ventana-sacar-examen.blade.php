{{-- Ventana para pasar a otra fecha o cancelar un examen que quedó pendiente en su cita (App\Livewire\Agenda\SacaExamenesDeCita). --}}
<flux:modal wire:model="mostrarSacarExamen" class="w-full max-w-xl">
    @if ($this->porSacar)
        <form wire:submit="sacarExamen" class="flex flex-col gap-6">
            <div>
                <flux:heading size="lg">{{ $this->porSacar->tipoExamen->nombre }}: otra fecha o cancelar</flux:heading>
                <flux:subheading>{{ $this->porSacar->orden->paciente->nombre_completo }} · Orden {{ $this->porSacar->orden->numero }} · {{ $this->porSacar->cita?->cuando() }}</flux:subheading>
            </div>

            <flux:text class="text-sm">La atención de esta cita ya empezó con otro examen, así que este se resuelve aparte. La cita sigue para los demás.</flux:text>

            <flux:radio.group wire:model="destinoExamen" label="¿Qué pasa con el examen?">
                <flux:radio value="aplazado" label="Se hará otro día" description="Queda Aplazado y sin cita. Después se agenda con la misma orden." />
                <flux:radio value="cancelado" label="Ya no se hará" description="Queda Cancelado. No se puede deshacer: para hacerlo habría que crear otra orden." />
            </flux:radio.group>
            <flux:error name="destino" />

            <div class="flex flex-col gap-2">
                <flux:textarea wire:model="motivoSacar" label="Motivo" rows="2" maxlength="500" required placeholder="Por ejemplo, el trabajador tuvo que irse" />
                <flux:error name="motivo" />
            </div>

            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close><flux:button>Volver</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    @endif
</flux:modal>
