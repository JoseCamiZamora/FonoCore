<div class="mx-auto flex w-full max-w-4xl flex-col gap-6" x-data="avisoSinGuardar">
    <flux:link :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate>← Volver a la ficha del paciente</flux:link>

    <flux:heading size="xl" level="1">Nueva orden</flux:heading>

    {{-- Paciente --}}
    <section aria-label="Paciente" class="flex flex-wrap items-center gap-4 rounded-xl border border-zinc-200 bg-white px-5 py-4 dark:border-zinc-700 dark:bg-zinc-900">
        @if ($paciente->foto_ruta)
            <img src="{{ route('archivos.paciente.foto', $paciente) }}" alt="" class="size-12 rounded-full object-cover" />
        @else
            <flux:icon.user-circle class="size-12 text-zinc-400" />
        @endif
        <div class="flex min-w-60 flex-1 flex-col">
            <span class="font-semibold">{{ $paciente->nombre_completo }}</span>
            <span class="text-sm tabular-nums text-zinc-600 dark:text-zinc-300">
                {{ $paciente->tipoDocumento->codigo }} {{ $paciente->numero_documento }}
                @if ($this->edad !== null)
                    · {{ $this->edad }} {{ $this->edad === 1 ? 'año' : 'años' }} a la fecha de la orden
                @endif
            </span>
        </div>
        <div class="flex flex-col text-sm">
            <span class="text-zinc-600 dark:text-zinc-300">Empresa actual</span>
            <span class="font-semibold">{{ $empresaActual?->razon_social ?? 'Independiente' }}</span>
        </div>
    </section>

    @error('paciente')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror

    <form wire:submit="guardar" class="con-obligatorios flex flex-col gap-8 rounded-xl border border-zinc-200 bg-white p-6 sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:text class="text-sm">Los campos con * son obligatorios.</flux:text>

        {{-- Exámenes --}}
        <flux:fieldset>
            <flux:legend>Exámenes solicitados <span aria-hidden="true">*</span></flux:legend>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($this->tiposExamen as $tipo)
                    <label wire:key="examen-{{ $tipo->id }}" class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-zinc-300 px-4 py-3 has-[:checked]:border-accent has-[:checked]:bg-accent/5 dark:border-zinc-600">
                        <input type="checkbox" wire:model="form.examenes" value="{{ $tipo->id }}" class="mt-0.5 size-5 accent-[var(--color-accent)]" />
                        <span class="flex flex-col">
                            <span class="text-sm font-semibold">{{ $tipo->nombre }}</span>
                            @isset($nombresEnfasis[$enfasisPorExamen[$tipo->codigo] ?? ''])
                                <span class="text-sm text-zinc-600 dark:text-zinc-300">Énfasis: {{ $nombresEnfasis[$enfasisPorExamen[$tipo->codigo]] }}</span>
                            @endisset
                        </span>
                    </label>
                @endforeach
            </div>
            <flux:error name="form.examenes" />
            <flux:error name="form.examenes.0" />
            <flux:text class="mt-2 text-sm">Quedan en estado Asignado y sin cita. La cita se pone después en la agenda de la Doctora.</flux:text>
        </flux:fieldset>

        {{-- Evaluación --}}
        <flux:fieldset class="border-t border-zinc-200 pt-6 dark:border-zinc-700">
            <flux:legend>Evaluación</flux:legend>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model.live.blur="form.fecha" type="date" label="Fecha de la orden" required :max="now()->format('Y-m-d')" />
                <flux:select wire:model="form.tipo_evaluacion_id" label="Tipo de evaluación" required>
                    <flux:select.option value="">Elija…</flux:select.option>
                    @foreach ($tiposEvaluacion as $tipo)
                        <flux:select.option :value="$tipo->id">{{ $tipo->nombre }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </flux:fieldset>

        {{-- Empresa --}}
        <flux:fieldset class="border-t border-zinc-200 pt-6 dark:border-zinc-700">
            <flux:legend>Empresa</flux:legend>
            @if ($paciente->es_independiente)
                <flux:callout icon="information-circle">
                    <flux:callout.text>El paciente es <strong>independiente</strong>: la orden no lleva empresa convenio ni usuaria.</flux:callout.text>
                </flux:callout>
            @else
                <div class="flex flex-col gap-4">
                    <div class="flex flex-col gap-1">
                        <livewire:registro.empresas.selector-empresa wire:model="form.empresa_convenio_id" etiqueta="Empresa convenio (pide y paga el examen)" :obligatorio="true" :key="'empresa-convenio'" />
                        <flux:text class="text-sm">Propuesta desde la empresa actual del paciente. Es la que ve el certificado en el portal.</flux:text>
                        <flux:error name="form.empresa_convenio_id" />
                    </div>

                    <flux:checkbox wire:model.live="form.otra_empresa_usuaria" label="La empresa donde trabaja es otra (empresa usuaria)" />

                    @if ($form->otra_empresa_usuaria)
                        <div class="flex flex-col gap-1">
                            <livewire:registro.empresas.selector-empresa wire:model="form.empresa_usuaria_id" etiqueta="Empresa usuaria (donde trabaja)" :obligatorio="true" :key="'empresa-usuaria'" />
                            <flux:text class="text-sm">Por ejemplo, cuando una temporal (convenio) envía al trabajador a otra empresa.</flux:text>
                            <flux:error name="form.empresa_usuaria_id" />
                        </div>
                    @endif
                </div>
            @endif
        </flux:fieldset>

        {{-- Información laboral --}}
        <flux:fieldset class="border-t border-zinc-200 pt-6 dark:border-zinc-700">
            <flux:legend>Información laboral</flux:legend>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="form.cargo" label="Cargo a desempeñar" required maxlength="150" />
                <flux:input wire:model="form.area" label="Área" maxlength="100" placeholder="Por ejemplo, Bodega" />
                <div class="sm:col-span-2">
                    <flux:textarea wire:model="form.descripcion_cargo" label="Descripción del cargo" rows="3" maxlength="1000" placeholder="Tareas principales y exposición a ruido o uso de la voz" />
                </div>
                <flux:select wire:model="form.turno_id" label="Turno" required>
                    {{-- Opción vacía elegible: el placeholder de Flux va deshabilitado y el navegador mostraría la primera opción sin que esté elegida. --}}
                    <flux:select.option value="">Elija…</flux:select.option>
                    @foreach ($turnos as $opcion)
                        <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.rango_salarial_id" label="Rango salarial" required>
                    {{-- Opción vacía elegible: el placeholder de Flux va deshabilitado y el navegador mostraría la primera opción sin que esté elegida. --}}
                    <flux:select.option value="">Elija…</flux:select.option>
                    @foreach ($rangosSalariales as $opcion)
                        <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="sm:col-span-2">
                    <flux:radio.group wire:model="form.fuente_exposicion_id" label="Fuente de la exposición a riesgo" variant="segmented" required>
                        @foreach ($fuentesExposicion as $opcion)
                            <flux:radio :value="$opcion->id" :label="$opcion->nombre" />
                        @endforeach
                    </flux:radio.group>
                </div>
            </div>
        </flux:fieldset>

        {{-- Acompañante --}}
        <flux:fieldset class="border-t border-zinc-200 pt-6 dark:border-zinc-700">
            <flux:legend>Acompañante</flux:legend>
            <div class="flex flex-col gap-4">
                @if ($this->esMenor)
                    <flux:callout variant="warning" icon="exclamation-triangle" role="status">
                        <flux:callout.text>El paciente es <strong>menor de edad</strong> a la fecha de la orden: el acompañante es obligatorio.</flux:callout.text>
                    </flux:callout>
                @else
                    <flux:checkbox wire:model.live="form.requiere_acompanante" label="Requiere acompañante (por ejemplo, adulto mayor dependiente)" />
                @endif

                @if ($this->esMenor || $form->requiere_acompanante)
                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="form.acompanante_nombre" label="Nombre completo" required maxlength="150" />
                        <flux:input wire:model="form.acompanante_documento" label="Documento" required maxlength="20" inputmode="numeric" />
                        <flux:input wire:model="form.acompanante_parentesco" label="Parentesco" required maxlength="60" placeholder="Madre, hijo, cuidador…" />
                        <flux:input wire:model="form.acompanante_telefono" type="tel" label="Teléfono" required maxlength="30" />
                        <div class="sm:col-span-2">
                            <flux:checkbox wire:model.live="form.responsable_es_otro" label="El responsable es otra persona" />
                        </div>
                    </div>

                    @if ($form->responsable_es_otro)
                        <div class="grid gap-5 sm:grid-cols-2">
                            <flux:input wire:model="form.responsable_nombre" label="Nombre del responsable" required maxlength="150" />
                            <flux:input wire:model="form.responsable_documento" label="Documento del responsable" required maxlength="20" inputmode="numeric" />
                            <flux:input wire:model="form.responsable_parentesco" label="Parentesco del responsable" required maxlength="60" />
                            <flux:input wire:model="form.responsable_telefono" type="tel" label="Teléfono del responsable" required maxlength="30" />
                        </div>
                    @endif
                @endif
            </div>
        </flux:fieldset>

        <div class="flex flex-wrap justify-end gap-3 border-t border-zinc-200 pt-6 dark:border-zinc-700">
            <flux:button :href="route('pacientes.editar', ['paciente' => $paciente, 'seccion' => 'ordenes'])" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Crear orden</flux:button>
        </div>
    </form>
</div>
