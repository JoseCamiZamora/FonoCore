{{-- Auditoría (HC-F5-06; maqueta aprobada el 17 de diciembre de 2026). Lo reservado llega ya oculto de FilasAuditoria. --}}
@php
    $colores = ['Creó' => 'teal', 'Cerró' => 'green', 'Desactivó' => 'amber', 'Borró' => 'red', 'Canceló' => 'amber', 'Descargó' => 'blue'];
@endphp
<div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Auditoría</flux:heading>
            <flux:subheading>Quién hizo qué y cuándo. Nadie puede editar ni borrar estos registros.</flux:subheading>
        </div>
        @if ($pagina->total() > 0)
            <flux:button icon="arrow-down-tray" :href="route('admin.auditoria.excel', $aplicados)">Exportar a Excel</flux:button>
        @endif
    </div>

    @if (session('aviso'))
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="session('aviso')" />
    @endif

    <form wire:submit="buscar" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <flux:input wire:model="desde" type="date" label="Desde" />
            <flux:input wire:model="hasta" type="date" label="Hasta" />
            <flux:select wire:model="usuario" label="Quién">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($usuarios as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="accion" label="Qué hizo">
                <flux:select.option value="">Todo</flux:select.option>
                @foreach ($acciones as $valor => $texto)
                    <flux:select.option :value="$valor">{{ $texto }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="grupo" label="En qué">
                <flux:select.option value="">Todo</flux:select.option>
                @foreach ($grupos as $valor => $texto)
                    <flux:select.option :value="$valor">{{ $texto }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="orden" label="No. de orden" inputmode="numeric" placeholder="Por ejemplo, 122" />
        </div>
        <div class="flex flex-wrap justify-end gap-3">
            <flux:button wire:click="limpiar">Última semana</flux:button>
            <flux:button type="submit" variant="primary" icon="magnifying-glass">Buscar</flux:button>
        </div>
    </form>

    <div class="flex flex-wrap items-start gap-6">
        <div class="flex min-w-0 flex-[2_1_560px] flex-col gap-3">
            <p role="status" class="text-sm font-semibold">{{ $pagina->total() }} {{ $pagina->total() === 1 ? 'registro' : 'registros' }}</p>
            <flux:table :paginate="$pagina">
                <flux:table.columns>
                    <flux:table.column>Fecha y hora</flux:table.column>
                    <flux:table.column>Quién</flux:table.column>
                    <flux:table.column>Qué hizo</flux:table.column>
                    <flux:table.column>En qué</flux:table.column>
                    <flux:table.column><span class="sr-only">Detalle</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($filas as $fila)
                        @php($esta = $detalle !== null && $detalle['clave'] === $fila['clave'])
                        <flux:table.row :key="$fila['clave']" @class(['bg-accent/5' => $esta])>
                            <flux:table.cell class="tabular-nums">{{ $fila['fecha']->format('d/m/Y') }}<span class="block text-xs">{{ $fila['fecha']->format('H:i:s') }}</span></flux:table.cell>
                            <flux:table.cell class="font-semibold">{{ $fila['quien'] }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$colores[$fila['accion']] ?? 'zinc'">{{ $fila['accion'] }}</flux:badge></flux:table.cell>
                            <flux:table.cell class="whitespace-normal">{{ $fila['en_que'] }}@if ($fila['referencia'] !== '')<span class="block text-xs">{{ $fila['referencia'] }}</span>@endif</flux:table.cell>
                            <flux:table.cell>
                                @if ($esta)
                                    <span class="text-sm font-semibold text-accent-content">Abierto</span>
                                @else
                                    <flux:button size="sm" variant="ghost" wire:click="abrir('{{ $fila['clave'] }}')">Ver cambio</flux:button>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5">Ningún registro coincide con los filtros.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        @if ($detalle)
            <section aria-label="Detalle del registro" class="flex min-w-0 flex-[1_1_340px] flex-col gap-4 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
                <div>
                    <flux:heading size="lg" level="2">{{ $detalle['quien'] }} · {{ mb_strtolower($detalle['accion']) }} · {{ mb_strtolower($detalle['en_que']) }}</flux:heading>
                    <flux:text class="text-sm">
                        {{ $detalle['fecha']->format('d/m/Y \a \l\a\s H:i:s') }}@if ($detalle['referencia'] !== '') · {{ $detalle['referencia'] }}@endif
                        @if ($detalle['equipo'] !== '' || $detalle['ip'] !== '')
                            <span class="block">Desde {{ $detalle['equipo'] ?: 'un equipo sin identificar' }}@if ($detalle['ip'] !== '') · IP {{ $detalle['ip'] }}@endif</span>
                        @endif
                    </flux:text>
                </div>
                @if ($detalle['campos'] === [])
                    <flux:text class="text-sm">El registro no guardó campos.</flux:text>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-zinc-200 text-start dark:border-zinc-700">
                                    <th scope="col" class="py-2 pe-3 text-start font-semibold">Campo</th>
                                    <th scope="col" class="py-2 pe-3 text-start font-semibold">Antes</th>
                                    <th scope="col" class="py-2 text-start font-semibold">Después</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($detalle['campos'] as $campo)
                                    <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                                        <th scope="row" class="py-2 pe-3 text-start font-medium">{{ $campo['campo'] }}</th>
                                        @foreach (['antes', 'despues'] as $lado)
                                            <td class="break-all py-2 pe-3 {{ $campo['reservado'] ? 'text-zinc-600 dark:text-zinc-300' : '' }}">
                                                @if ($campo['reservado'])
                                                    <span class="inline-flex items-center gap-1"><flux:icon.lock-closed class="size-3.5" />Reservado</span>
                                                @else
                                                    {{ $campo[$lado] }}
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="rounded-lg bg-accent/5 px-4 py-3 text-sm">Los datos clínicos y los datos personales del paciente aparecen como «Reservado»: consta que cambiaron, quién y cuándo, pero no su valor.</p>
            </section>
        @endif
    </div>
</div>
