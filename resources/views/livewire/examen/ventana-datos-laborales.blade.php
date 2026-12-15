{{-- Corregir los datos laborales de la orden desde la historia (HC-F3-04). La empresa y el tipo de evaluación no se cambian aquí. --}}
<flux:modal wire:model="mostrarDatosLaborales" class="w-full max-w-2xl">
    <form wire:submit="guardarDatosLaborales" x-on:input.stop x-on:change.stop class="flex flex-col gap-5">
        <div>
            <flux:heading size="lg">Datos laborales</flux:heading>
            <flux:text class="text-sm">Se corrigen en la orden {{ $this->examen->orden->numero }} y quedan en la auditoría. La empresa, el convenio y el tipo de evaluación se cambian en la orden.</flux:text>
        </div>
        @error('examen') <flux:callout variant="danger" :heading="$message" /> @enderror
        @error('laborales.orden') <flux:callout variant="danger" :heading="$message" /> @enderror
        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="laborales.cargo" label="Cargo *" maxlength="150" />
            <flux:input wire:model="laborales.area" label="Área" maxlength="100" />
            <div class="sm:col-span-2">
                <flux:textarea wire:model="laborales.descripcion_cargo" label="Descripción del cargo" rows="2" maxlength="1000" />
            </div>
            @if ($catalogosLaborales)
                @foreach (['turno_id' => ['Turno *', 'turnos'], 'rango_salarial_id' => ['Rango salarial *', 'rangos'], 'fuente_exposicion_id' => ['Fuente de la exposición *', 'fuentes']] as $campo => [$etiqueta, $lista])
                    <flux:select wire:model="laborales.{{ $campo }}" :label="$etiqueta" wire:key="laboral-{{ $campo }}">
                        <flux:select.option value="">Elija una opción</flux:select.option>
                        @foreach ($catalogosLaborales[$lista] as $id => $nombre)
                            <flux:select.option :value="$id">{{ $nombre }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endforeach
            @endif
        </div>
        <div class="flex flex-wrap justify-end gap-3">
            <flux:modal.close><flux:button>Cancelar</flux:button></flux:modal.close>
            <flux:button type="submit" variant="primary">Guardar datos laborales</flux:button>
        </div>
    </form>
</flux:modal>
