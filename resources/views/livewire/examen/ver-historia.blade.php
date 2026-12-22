@php($examen = $this->examen)
@php($cerrada = $examen->estado === \App\Enums\EstadoExamen::Cerrado)
<div>
    @include('livewire.examen.encabezado', ['examen' => $examen])

    <main class="mx-auto flex max-w-7xl flex-col gap-5 px-4 py-7 sm:px-8">
        <div>
            <flux:heading size="xl" level="1">{{ match ($examen->estado) { \App\Enums\EstadoExamen::Cerrado => 'Historia cerrada', \App\Enums\EstadoExamen::Cancelado => 'Historia cancelada', default => 'Historia sin cerrar' } }}</flux:heading>
            <flux:text class="text-sm">
                @if ($cerrada)
                    La cerró {{ $examen->profesional?->usuario->name }} el {{ $examen->cerrado_en?->timezone(config('app.timezone'))->format('d/m/Y \a \l\a\s H:i') }}. No se puede modificar.
                @elseif ($examen->estado === \App\Enums\EstadoExamen::Cancelado)
                    La atendía {{ $examen->profesional?->usuario->name }}. Motivo: {{ $examen->motivo_cancelacion }}
                @else
                    Estado: {{ $examen->estado->etiqueta() }}. La atiende {{ $examen->profesional?->usuario->name }}.
                @endif
            </flux:text>
        </div>

        @if (session('estado'))
            <flux:callout variant="success" icon="check-circle" :heading="session('estado')" />
        @endif
        @if ($examen->plantilla?->es_borrador)
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Esta historia se hizo con una plantilla de prueba, sin la aprobación de la profesional." />
        @endif

        @if ($queSigue)
            @include('livewire.examen.que-sigue')
        @endif

        <div @class(['grid items-start gap-5', 'lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]' => $cerrada])>
            <div class="flex min-w-0 flex-col gap-5">
                @include('livewire.examen.datos-heredados')
                @include('livewire.examen.respuestas')
                <flux:text class="text-sm">Plantilla: {{ $examen->tipoExamen->nombre }}, versión {{ $examen->plantilla?->version }}.</flux:text>
            </div>

            @if ($cerrada)
                <aside aria-label="Documentos y notas aclaratorias" class="flex min-w-0 flex-col gap-5">
                    @include('livewire.examen.documentos')
                    <section class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:heading size="lg" level="2">Notas aclaratorias</flux:heading>
                        @forelse ($examen->notas as $nota)
                            <article wire:key="nota-{{ $nota->id }}" class="flex flex-col gap-1 border-t border-zinc-200 pt-4 text-sm dark:border-zinc-700">
                                <p class="text-zinc-600 dark:text-zinc-300">{{ $nota->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ $nota->usuario->name }}</p>
                                <h3 class="font-semibold">{{ $nota->motivo }}</h3>
                                <p class="whitespace-pre-line break-words">{{ $nota->texto }}</p>
                                @if ($nota->corrigeCertificado())
                                    <p class="mt-1 whitespace-pre-line break-words"><strong>Corrige el certificado.</strong> Resultado: {{ $nota->certificado_resultado->etiqueta() }}. Restricciones: {{ $nota->certificado_restricciones ?? 'ninguna' }}</p>
                                @endif
                            </article>
                        @empty
                            <flux:text class="text-sm">No hay notas.</flux:text>
                        @endforelse
                    </section>

                    @can('anotar', $examen)
                        <form wire:submit="agregarNota" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                            <flux:heading size="lg" level="2">Agregar una nota</flux:heading>
                            <flux:input wire:model="motivo" label="Motivo *" maxlength="200" placeholder="Por ejemplo, error de digitación" />
                            <flux:textarea wire:model="texto" label="Nota *" rows="5" maxlength="4000" />
                            @if ($llevaCertificado)
                                <flux:checkbox wire:model.live="corrigeCertificado" label="También corrige el certificado de la empresa" />
                                @if ($corrigeCertificado)
                                    <div class="flex flex-col gap-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                                        <flux:text class="text-sm">Escriba cómo debe quedar. La empresa verá solo la versión nueva, con la fecha de la corrección; el motivo y la nota no le aparecen.</flux:text>
                                        <flux:select wire:model="certificadoResultado" label="Resultado *">
                                            @foreach ($resultados as $resultado)
                                                <flux:select.option :value="$resultado->value">{{ $resultado->etiqueta() }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:textarea wire:model="certificadoRestricciones" label="Restricciones para el trabajo" rows="3" :maxlength="\App\Actions\Examenes\AgregarNotaAclaratoria::MAX_RESTRICCIONES" description:trailing="No escriba diagnósticos ni hallazgos. Si no hay restricciones, déjelo vacío." />
                                    </div>
                                @endif
                            @endif
                            <flux:text class="text-sm">Queda con su nombre, la fecha y la hora. No se puede editar ni borrar.</flux:text>
                            <div><flux:button type="submit" variant="primary">Guardar nota</flux:button></div>
                        </form>
                    @endcan
                </aside>
            @endif
        </div>
    </main>
</div>
