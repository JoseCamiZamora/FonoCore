<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Profesionales</flux:heading>
        <flux:subheading>Datos que firman la historia clínica. Cada profesional es un usuario con el rol Doctora.</flux:subheading>
    </div>

    @if (session('estado'))
        <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
    @endif

    <div class="flex flex-wrap items-start gap-6">
        <div class="min-w-0 flex-1 basis-80 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <ul role="list" class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->candidatas as $usuario)
                    <li wire:key="profesional-{{ $usuario->id }}">
                        <button
                            type="button"
                            wire:click="elegir({{ $usuario->id }})"
                            @class([
                                'flex min-h-14 w-full items-center justify-between gap-3 px-4 py-3 text-start',
                                'bg-accent/5' => $usuarioId === $usuario->id,
                            ])
                        >
                            <span class="flex flex-col">
                                <span class="text-sm font-semibold">{{ $usuario->name }}</span>
                                <span class="text-sm text-zinc-600 dark:text-zinc-300">{{ $usuario->email }}</span>
                            </span>
                            @if (! $usuario->profesional)
                                <flux:badge size="sm" color="amber">Sin datos</flux:badge>
                            @elseif (! $usuario->profesional->activo)
                                <flux:badge size="sm" color="zinc">Inactiva</flux:badge>
                            @elseif (! $usuario->profesional->datosCompletos())
                                <flux:badge size="sm" color="amber">Falta la firma</flux:badge>
                            @else
                                <flux:badge size="sm" color="teal">Completos</flux:badge>
                            @endif
                        </button>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-zinc-600 dark:text-zinc-300">
                        No hay usuarios con el rol Doctora. Créelos en <flux:link :href="route('admin.usuarios.crear')" wire:navigate>Usuarios</flux:link>.
                    </li>
                @endforelse
            </ul>
        </div>

        <div class="min-w-0 flex-1 basis-96">
            @if ($seleccionada)
                <form wire:submit="guardar" class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading size="lg">{{ $seleccionada->name }}</flux:heading>
                    @error('usuario') <flux:callout variant="danger" :heading="$message" /> @enderror

                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="registro_profesional" label="Registro profesional" required maxlength="50" />
                        <flux:input wire:model="especialidad" label="Especialidad" required maxlength="100" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <flux:label>Firma</flux:label>
                        <div class="flex flex-wrap items-center gap-4">
                            <div class="flex h-24 w-56 items-center justify-center rounded-lg border border-dashed border-zinc-300 bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800">
                                @if ($firma && in_array($firma->extension(), config('profesionales.firma_formatos'), true))
                                    <img src="{{ $firma->temporaryUrl() }}" alt="Vista previa de la firma nueva" class="max-h-20 max-w-52 object-contain" />
                                @elseif ($seleccionada->profesional?->firma_ruta)
                                    <img src="{{ route('archivos.firma', $seleccionada->profesional) }}" alt="Firma de {{ $seleccionada->name }}" class="max-h-20 max-w-52 object-contain" />
                                @else
                                    <span class="text-sm text-zinc-500">Sin firma</span>
                                @endif
                            </div>
                            <div class="flex flex-col gap-1">
                                <input type="file" wire:model="firma" accept="image/png,image/jpeg" aria-label="Imagen de la firma" class="text-sm" />
                                <flux:text size="sm">PNG o JPG, fondo blanco o transparente, hasta {{ config('profesionales.firma_max_kb') }} KB. Se guarda en un disco privado.</flux:text>
                            </div>
                        </div>
                        <flux:error name="firma" />
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-5 dark:border-zinc-700">
                        <div>
                            @if ($seleccionada->profesional)
                                @can('cambiarEstado', $seleccionada->profesional)
                                    @if ($seleccionada->profesional->activo)
                                        <flux:button variant="danger" wire:click="cambiarEstado(false)">Desactivar profesional</flux:button>
                                    @else
                                        <flux:button wire:click="cambiarEstado(true)">Reactivar profesional</flux:button>
                                    @endif
                                @endcan
                            @endif
                        </div>
                        <flux:button type="submit" variant="primary">Guardar</flux:button>
                    </div>
                </form>
            @else
                <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center text-sm text-zinc-600 dark:border-zinc-600 dark:text-zinc-300">
                    Elija una profesional de la lista.
                </div>
            @endif
        </div>
    </div>
</div>
