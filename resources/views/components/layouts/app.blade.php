<x-layouts.app.sidebar>
    <flux:main>
        {{-- Barra superior con el buscador de pacientes (decisión del 21 dic 2026): solo para quien ve pacientes. --}}
        @can('viewAny', \App\Models\Paciente::class)
            <div class="-mx-6 -mt-6 mb-6 border-b border-zinc-200 px-6 py-3 lg:-mx-8 lg:-mt-8 lg:mb-8 lg:px-8 dark:border-zinc-700">
                <livewire:registro.pacientes.buscador-pacientes />
            </div>
        @endcan

        {{ $slot }}
    </flux:main>
</x-layouts.app.sidebar>
