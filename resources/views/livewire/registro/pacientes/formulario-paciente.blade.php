<div @class(['mx-auto flex w-full flex-col gap-6', 'max-w-6xl' => $seccion === 'ordenes', 'max-w-4xl' => $seccion !== 'ordenes'])>
    <flux:link :href="route('pacientes.index')" wire:navigate>← Volver a pacientes</flux:link>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif

    @if (session('aviso'))
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="session('aviso')" />
    @endif

    @if ($paso === 'documento')
        {{-- Paso 1: búsqueda previa por documento, para no crear duplicados. --}}
        <div>
            <flux:heading size="xl" level="1">Registrar paciente</flux:heading>
            <flux:subheading>Primero buscamos el documento: si el paciente ya existe, abrimos su ficha.</flux:subheading>
        </div>

        <form wire:submit="buscarDocumento" class="flex flex-col gap-6">
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:select wire:model="form.tipo_documento_id" label="Tipo de documento" required>
                    @foreach ($tiposDocumento as $tipo)
                        <flux:select.option :value="$tipo->id">{{ $tipo->nombre }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.numero_documento" label="Número de documento" required maxlength="20" autocomplete="off" autofocus />
            </div>

            <div class="flex flex-wrap justify-end gap-3 border-t border-zinc-200 pt-6 dark:border-zinc-700">
                <flux:button :href="route('pacientes.index')" wire:navigate>Cancelar</flux:button>
                <flux:button type="submit" variant="primary" icon="magnifying-glass">Buscar documento</flux:button>
            </div>
        </form>
    @else
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">
                    {{ $editando ? $form->paciente->nombre_completo : 'Registrar paciente' }}
                </flux:heading>
                <flux:subheading>
                    @if ($editando)
                        {{ $form->paciente->tipoDocumento->codigo }} {{ $form->paciente->numero_documento }}
                        @if ($form->paciente->edad() !== null)
                            · {{ $form->paciente->edad() }} años
                        @endif
                    @else
                        El documento {{ $form->numero_documento }} no está registrado. Complete los datos del paciente.
                    @endif
                </flux:subheading>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($editando && ! $form->paciente->registro_completo)
                    <flux:badge color="amber" icon="exclamation-triangle">Registro incompleto</flux:badge>
                @endif
                @if ($editando)
                    @can('create', \App\Models\Orden::class)
                        @if ($form->paciente->registro_completo)
                            <flux:button variant="primary" icon="plus" :href="route('pacientes.ordenes.crear', $form->paciente)" wire:navigate>Nueva orden</flux:button>
                        @else
                            <flux:button variant="primary" icon="plus" disabled aria-describedby="motivo-sin-orden">Nueva orden</flux:button>
                            <span id="motivo-sin-orden" class="w-full text-sm text-zinc-600 dark:text-zinc-300">Complete el registro para poder crearle una orden.</span>
                        @endif
                    @endcan
                @endif
            </div>
        </div>

        @if ($editando)
            <nav aria-label="Secciones de la ficha" class="flex gap-1 border-b border-zinc-200 dark:border-zinc-700">
                @foreach (['datos' => 'Datos del paciente', 'ordenes' => 'Órdenes'] as $valor => $titulo)
                    <button
                        type="button"
                        wire:click="$set('seccion', '{{ $valor }}')"
                        @if ($seccion === $valor) aria-current="page" @endif
                        @class([
                            'min-h-11 border-b-2 px-4 text-sm',
                            'border-accent font-semibold text-accent-content' => $seccion === $valor,
                            'border-transparent text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white' => $seccion !== $valor,
                        ])
                    >
                        {{ $titulo }}@if ($valor === 'ordenes') ({{ $form->paciente->ordenes()->count() }})@endif
                    </button>
                @endforeach
            </nav>
        @endif

        @if ($editando && $seccion === 'ordenes')
            <livewire:registro.ordenes.ordenes-paciente :paciente="$form->paciente" :key="'ordenes-'.$form->paciente->id" />
        @else
        @if ($editando && ! $form->paciente->registro_completo)
            <flux:callout variant="warning" icon="exclamation-triangle">
                <flux:callout.heading>Registro incompleto</flux:callout.heading>
                <flux:callout.text>
                    Falta: {{ implode(', ', \App\Support\Pacientes\DatosPaciente::faltantes($form->paciente)) }}.
                    Complételo aquí y guarde; hasta entonces no se le pueden crear órdenes.
                </flux:callout.text>
            </flux:callout>
        @endif

        <form wire:submit="guardar" class="flex flex-col gap-8">
            {{-- Identificación --}}
            <flux:fieldset>
                <flux:legend>Identificación</flux:legend>

                <div class="grid gap-6 md:grid-cols-[14rem_1fr]">
                    {{-- Foto: cámara web (getUserMedia) o archivo. Se comprime al guardar. --}}
                    <div
                        class="flex flex-col gap-3"
                        x-data="{
                            stream: null,
                            activa: false,
                            subiendo: false,
                            error: '',
                            async encender() {
                                this.error = '';
                                if (! navigator.mediaDevices?.getUserMedia) {
                                    this.error = 'Este navegador no permite usar la cámara aquí. Suba un archivo.';
                                    return;
                                }
                                try {
                                    this.stream = await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false });
                                    this.$refs.video.srcObject = this.stream;
                                    this.activa = true;
                                } catch (e) {
                                    this.error = 'No se pudo abrir la cámara. Revise el permiso del navegador o suba un archivo.';
                                }
                            },
                            apagar() {
                                this.stream?.getTracks().forEach((pista) => pista.stop());
                                this.stream = null;
                                this.activa = false;
                            },
                            tomar() {
                                const video = this.$refs.video;
                                const lienzo = document.createElement('canvas');
                                lienzo.width = video.videoWidth;
                                lienzo.height = video.videoHeight;
                                lienzo.getContext('2d').drawImage(video, 0, 0);
                                lienzo.toBlob((imagen) => {
                                    this.subiendo = true;
                                    $wire.upload(
                                        'foto',
                                        new File([imagen], 'foto-camara.jpg', { type: 'image/jpeg' }),
                                        () => { this.subiendo = false; this.apagar(); },
                                        () => { this.subiendo = false; this.error = 'No se pudo subir la foto. Intente de nuevo.'; },
                                    );
                                }, 'image/jpeg', 0.92);
                            },
                            destroy() { this.apagar(); },
                        }"
                    >
                        <flux:label>Foto <span aria-hidden="true">*</span></flux:label>

                        <div class="relative flex aspect-[3/4] w-full items-center justify-center overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
                            <div wire:ignore class="absolute inset-0" x-show="activa" x-cloak>
                                <video x-ref="video" autoplay playsinline muted class="h-full w-full object-cover" aria-label="Vista de la cámara"></video>
                            </div>

                            <div x-show="! activa" class="h-full w-full">
                                @if ($foto && in_array(strtolower($foto->getClientOriginalExtension()), config('registro.foto_formatos'), true))
                                    <img src="{{ $foto->temporaryUrl() }}" alt="Foto nueva del paciente" class="h-full w-full object-cover" />
                                @elseif ($form->paciente?->foto_ruta)
                                    <img src="{{ route('archivos.paciente.foto', $form->paciente) }}?v={{ $form->paciente->updated_at?->timestamp }}" alt="Foto de {{ $form->paciente->nombre_completo }}" class="h-full w-full object-cover" />
                                @else
                                    <div class="flex h-full flex-col items-center justify-center gap-2 text-zinc-500">
                                        <flux:icon.user-circle class="size-16" />
                                        <span class="text-sm">Sin foto</span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <flux:button size="sm" icon="camera" x-show="! activa" x-on:click="encender()">Cámara</flux:button>
                            <flux:button size="sm" variant="primary" icon="camera" x-show="activa" x-cloak x-on:click="tomar()" x-bind:disabled="subiendo">Tomar foto</flux:button>
                            <flux:button size="sm" x-show="activa" x-cloak x-on:click="apagar()">Cancelar</flux:button>
                        </div>

                        <label class="text-sm">
                            <span class="sr-only">Subir archivo de foto</span>
                            <input type="file" wire:model="foto" accept="image/jpeg,image/png" class="w-full text-sm" />
                        </label>
                        <div wire:loading wire:target="foto" class="text-sm text-zinc-600">Subiendo foto…</div>
                        <p x-show="error" x-text="error" x-cloak class="text-sm text-red-600" role="alert"></p>
                        <flux:error name="foto" />
                    </div>

                    <div class="grid content-start gap-5 sm:grid-cols-2">
                        <flux:select wire:model.live="form.tipo_documento_id" label="Tipo de documento" required>
                            @foreach ($tiposDocumento as $tipo)
                                <flux:select.option :value="$tipo->id">{{ $tipo->nombre }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <div class="flex flex-col gap-2">
                            <flux:input wire:model="form.numero_documento" label="Número de documento" required maxlength="20" autocomplete="off" />
                            @unless ($editando)
                                <flux:link class="text-sm" wire:click="cambiarDocumento" href="#" x-on:click.prevent>Buscar otro documento</flux:link>
                            @endunless
                        </div>

                        <flux:input wire:model="form.primer_nombre" label="Primer nombre" required maxlength="60" autocomplete="off" />
                        <flux:input wire:model="form.segundo_nombre" label="Segundo nombre" maxlength="60" autocomplete="off" />
                        <flux:input wire:model="form.primer_apellido" label="Primer apellido" required maxlength="60" autocomplete="off" />
                        <flux:input wire:model="form.segundo_apellido" label="Segundo apellido" maxlength="60" autocomplete="off" />

                        <flux:select wire:model="form.sexo_id" label="Sexo biológico" required>
                            <flux:select.option value="">Elija…</flux:select.option>
                            @foreach ($sexos as $sexo)
                                <flux:select.option :value="$sexo->id">{{ $sexo->nombre }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <div class="flex flex-col gap-2">
                            <flux:input wire:model.live.blur="form.fecha_nacimiento" type="date" label="Fecha de nacimiento" required :max="now()->format('Y-m-d')" />
                            @if ($this->edad !== null)
                                <flux:text class="text-sm" aria-live="polite">Edad: <strong>{{ $this->edad }} {{ $this->edad === 1 ? 'año' : 'años' }}</strong></flux:text>
                            @endif
                        </div>

                        @if ($this->pideNacionalidad())
                            <flux:select wire:model="form.nacionalidad_id" label="Nacionalidad" required>
                                <flux:select.option value="">Elija el país…</flux:select.option>
                                @foreach ($paises as $pais)
                                    <flux:select.option :value="$pais->id">{{ $pais->nombre }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                    </div>
                </div>
            </flux:fieldset>

            {{-- Residencia y contacto --}}
            <flux:fieldset>
                <flux:legend>Residencia y contacto</flux:legend>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <livewire:registro.pacientes.buscador-catalogo
                            catalogo="municipios"
                            etiqueta="Ciudad (municipio)"
                            marcador="Escriba el municipio"
                            wire:model="form.municipio_id"
                            :key="'buscador-municipio'"
                        />
                        <flux:error name="form.municipio_id" />
                    </div>
                    <flux:input wire:model="form.direccion" label="Dirección" required maxlength="200" />

                    <flux:radio.group wire:model="form.zona" label="Zona" variant="segmented">
                        @foreach ($zonas as $zona)
                            <flux:radio :value="$zona->value" :label="$zona->etiqueta()" />
                        @endforeach
                    </flux:radio.group>
                    <flux:input wire:model="form.telefono" label="Teléfono" type="tel" required maxlength="30" />

                    <flux:input wire:model="form.telefono_secundario" label="Teléfono secundario" type="tel" maxlength="30" />
                    <flux:input wire:model="form.correo" label="Correo" type="email" maxlength="150" />
                </div>
            </flux:fieldset>

            {{-- Seguridad social --}}
            <flux:fieldset>
                <flux:legend>Seguridad social</flux:legend>
                <div class="grid gap-5 sm:grid-cols-3">
                    <flux:select wire:model="form.eps_id" label="EPS" required>
                        <flux:select.option value="">Elija…</flux:select.option>
                        @foreach ($eps as $opcion)
                            <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}{{ $opcion->activo ? '' : ' (inactiva)' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="form.arl_id" label="ARL">
                        <flux:select.option value="">Sin ARL</flux:select.option>
                        @foreach ($arl as $opcion)
                            <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}{{ $opcion->activo ? '' : ' (inactiva)' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="form.afp_id" label="AFP">
                        <flux:select.option value="">Sin AFP</flux:select.option>
                        @foreach ($afp as $opcion)
                            <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}{{ $opcion->activo ? '' : ' (inactiva)' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </flux:fieldset>

            {{-- Vinculación laboral --}}
            <flux:fieldset>
                <flux:legend>Empresa actual</flux:legend>
                <div class="flex flex-col gap-4">
                    <flux:checkbox wire:model.live="form.es_independiente" label="Independiente (no trabaja para una empresa)" />

                    @unless ($form->es_independiente)
                        <livewire:registro.empresas.selector-empresa wire:model="form.empresa_id" etiqueta="Empresa donde trabaja" :key="'empresa-paciente'" />
                    @endunless
                    <flux:error name="form.empresa_id" />
                </div>
            </flux:fieldset>

            {{-- Datos sociodemográficos (opcionales) --}}
            <flux:fieldset>
                <flux:legend>Datos sociodemográficos <span class="font-normal text-zinc-500">(opcionales)</span></flux:legend>
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:select wire:model="form.identidad_genero_id" label="Identidad de género">
                        <flux:select.option value="">Sin dato</flux:select.option>
                        @foreach ($identidadesGenero as $opcion)
                            <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="form.grupo_etnico_id" label="Grupo étnico">
                        <flux:select.option value="">Sin dato</flux:select.option>
                        @foreach ($gruposEtnicos as $opcion)
                            <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="form.estado_civil_id" label="Estado civil">
                        <flux:select.option value="">Sin dato</flux:select.option>
                        @foreach ($estadosCiviles as $opcion)
                            <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="form.nivel_educativo_id" label="Nivel educativo">
                        <flux:select.option value="">Sin dato</flux:select.option>
                        @foreach ($nivelesEducativos as $opcion)
                            <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <livewire:registro.pacientes.buscador-catalogo
                            catalogo="ocupaciones"
                            etiqueta="Ocupación (CUOC)"
                            marcador="Escriba el cargo, por ejemplo «operario de montacargas»"
                            wire:model="form.cuoc_id"
                            :key="'buscador-ocupacion'"
                        />
                        <flux:error name="form.cuoc_id" />
                    </div>
                    <div class="sm:col-span-2">
                        <flux:textarea wire:model="form.composicion_familiar" label="Composición familiar" rows="2" maxlength="1000" placeholder="Con quién vive el paciente" />
                    </div>
                </div>
            </flux:fieldset>

            {{-- Discapacidad (dato sensible) --}}
            <flux:fieldset>
                <flux:legend>Discapacidad</flux:legend>
                <div class="flex flex-col gap-4">
                    <flux:switch wire:model.live="form.tiene_discapacidad" label="El paciente tiene una discapacidad" align="left" />

                    @if ($form->tiene_discapacidad)
                        <div class="flex flex-col gap-2">
                            <flux:label>Certificado de discapacidad <span class="font-normal text-zinc-500">(opcional)</span></flux:label>
                            @if ($form->paciente?->certificado_discapacidad_ruta && ! $certificado)
                                <flux:link :href="route('archivos.paciente.certificado', $form->paciente)" target="_blank">Ver el certificado guardado</flux:link>
                            @endif
                            <input type="file" wire:model="certificado" accept="application/pdf,image/jpeg,image/png" aria-label="Certificado de discapacidad" class="text-sm" />
                            <flux:text size="sm">PDF o imagen, hasta {{ intdiv((int) config('registro.certificado_max_kb'), 1024) }} MB. Se guarda en un disco privado.</flux:text>
                            <flux:error name="certificado" />
                        </div>
                    @endif
                </div>
            </flux:fieldset>

            <div class="flex flex-wrap justify-end gap-3 border-t border-zinc-200 pt-6 dark:border-zinc-700">
                <flux:button :href="route('pacientes.index')" wire:navigate>Cancelar</flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="guardar,foto,certificado">
                    {{ $editando ? 'Guardar cambios' : 'Registrar paciente' }}
                </flux:button>
            </div>
        </form>
        @endif
    @endif
</div>
