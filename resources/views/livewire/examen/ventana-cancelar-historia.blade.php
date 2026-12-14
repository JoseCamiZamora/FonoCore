{{-- Cancelar una historia abierta. Primero se guarda lo escrito, para que no se pierda. --}}
<flux:modal name="cancelar-historia" class="w-full max-w-lg">
    <div class="flex flex-col gap-5">
        <flux:heading size="lg">¿Cancelar la historia de {{ $this->examen->orden->paciente->nombre_completo }}?</flux:heading>
        <flux:text>{{ $this->examen->tipoExamen->nombre }}, orden {{ $this->examen->orden->numero }}. No se puede deshacer: para hacer este examen habría que crear otra orden. Lo que escribió se conserva en solo lectura.</flux:text>
        <flux:textarea wire:model="motivoCancelacion" label="Motivo *" rows="2" maxlength="500" placeholder="Por ejemplo, se abrió por error o el trabajador se fue" />
        <div class="flex flex-wrap justify-end gap-3">
            <flux:modal.close><flux:button>Seguir con la historia</flux:button></flux:modal.close>
            <flux:button variant="danger" x-on:click="if (await llamar('guardar')) $wire.cancelarHistoria()">Cancelar historia</flux:button>
        </div>
    </div>
</flux:modal>
