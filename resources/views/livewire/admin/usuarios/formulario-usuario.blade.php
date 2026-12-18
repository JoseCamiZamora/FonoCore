<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <flux:link :href="route('admin.usuarios.index')" wire:navigate>← Volver a usuarios</flux:link>

    <flux:heading size="xl" level="1">{{ $editando ? 'Editar usuario' : 'Nuevo usuario' }}</flux:heading>

    <form wire:submit="guardar" class="flex flex-col gap-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input wire:model="form.name" label="Nombre completo" required maxlength="255" autocomplete="off" />
            <flux:input wire:model="form.email" label="Correo" type="email" required maxlength="255" autocomplete="off" />
        </div>

        <flux:fieldset>
            <flux:legend>Roles <span class="font-normal text-zinc-500">(uno o varios)</span></flux:legend>
            <div class="flex flex-col gap-2">
                @foreach ($opcionesDeRoles as $valor => $opcion)
                    <label
                        wire:key="rol-{{ $valor }}"
                        @class([
                            'flex cursor-pointer items-start gap-3 rounded-lg border px-4 py-3',
                            'border-accent bg-accent/5' => in_array($valor, $form->roles, true),
                            'border-zinc-200 dark:border-zinc-700' => ! in_array($valor, $form->roles, true),
                        ])
                    >
                        <input type="checkbox" value="{{ $valor }}" wire:model.live="form.roles" class="mt-1 size-4 accent-[var(--color-accent)]" />
                        <span class="flex flex-col">
                            <span class="text-sm font-semibold">{{ $opcion['etiqueta'] }}</span>
                            <span class="text-sm text-zinc-600 dark:text-zinc-300">{{ $opcion['ayuda'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            <flux:error name="form.roles" />
        </flux:fieldset>

        @if ($form->esEmpresa())
            <div class="flex flex-col gap-2">
                <livewire:registro.empresas.selector-empresa wire:model="form.empresa_id" etiqueta="Empresa del usuario" :key="'empresa-usuario'" />
                <flux:text>Solo verá los certificados de las órdenes donde esta empresa es el convenio.</flux:text>
                <flux:error name="form.empresa_id" />
            </div>
        @endif

        @if ($firmaHistorias)
            <flux:callout icon="information-circle">
                <flux:callout.text>Después de guardar, complete sus datos profesionales (registro, especialidad y firma) en Profesionales. Sin ellos no podrá cerrar historias.</flux:callout.text>
            </flux:callout>
        @endif

        <flux:fieldset>
            <flux:legend>{{ $editando ? 'Nueva contraseña' : 'Contraseña' }}</flux:legend>
            <flux:text class="mb-3">
                Mínimo 12 caracteres, con mayúsculas, minúsculas, números y símbolos.
                {{ $editando ? 'Déjela vacía para no cambiarla.' : 'Entréguesela a la persona; puede cambiarla en Ajustes.' }}
            </flux:text>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="form.password" label="Contraseña" type="password" viewable :required="! $editando" autocomplete="new-password" />
                <flux:input wire:model="form.password_confirmation" label="Confirmar contraseña" type="password" viewable :required="! $editando" autocomplete="new-password" />
            </div>
        </flux:fieldset>

        <div class="flex flex-wrap justify-end gap-3 border-t border-zinc-200 pt-6 dark:border-zinc-700">
            <flux:button :href="route('admin.usuarios.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit" variant="primary">Guardar usuario</flux:button>
        </div>
    </form>
</div>
