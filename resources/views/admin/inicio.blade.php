<x-layouts.app title="Administración">
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
        <div>
            <flux:heading size="xl" level="1">Administración</flux:heading>
            <flux:subheading>Configuración del sistema. Nada se borra: se crea, se edita y se activa o desactiva.</flux:subheading>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            @can('viewAny', \App\Models\User::class)
                <a href="{{ route('admin.usuarios.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 hover:border-accent dark:border-zinc-700">
                    <flux:heading>Usuarios</flux:heading>
                    <flux:text>Quién entra y con qué roles. Primer ingreso por enlace al correo.</flux:text>
                </a>
            @endcan
            @can('viewAny', \App\Models\Profesional::class)
                <a href="{{ route('admin.profesionales.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 hover:border-accent dark:border-zinc-700">
                    <flux:heading>Profesionales</flux:heading>
                    <flux:text>Registro, especialidad y firma de quienes firman la historia clínica.</flux:text>
                </a>
            @endcan
            @can('viewAny', \App\Models\Equipo::class)
                <a href="{{ route('admin.equipos.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 hover:border-accent dark:border-zinc-700">
                    <flux:heading>Equipos</flux:heading>
                    <flux:text>Audiómetros y su calibración.</flux:text>
                </a>
            @endcan
            @can('viewAny', \App\Models\Empresa::class)
                <a href="{{ route('admin.empresas.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 hover:border-accent dark:border-zinc-700">
                    <flux:heading>Empresas</flux:heading>
                    <flux:text>Maestro de empresas, incluidas las inactivas.</flux:text>
                </a>
            @endcan
            @can(\App\Enums\Permiso::GestionarCatalogos->value)
                <a href="{{ route('admin.catalogos.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 hover:border-accent dark:border-zinc-700">
                    <flux:heading>Catálogos</flux:heading>
                    <flux:text>Listas de los formularios: internas editables y oficiales.</flux:text>
                </a>
            @endcan
            @can('viewAny', \OwenIt\Auditing\Models\Audit::class)
                <a href="{{ route('admin.auditoria.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 hover:border-accent dark:border-zinc-700">
                    <flux:heading>Auditoría</flux:heading>
                    <flux:text>Quién hizo qué y cuándo, sin datos clínicos ni personales del paciente.</flux:text>
                </a>
            @endcan
            @can('viewAny', \App\Models\EquivalenciaCie::class)
                <a href="{{ route('admin.equivalencias-cie.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 hover:border-accent dark:border-zinc-700">
                    <flux:heading>Equivalencias CIE</flux:heading>
                    <flux:text>Qué CIE-11 se propone al elegir cada CIE-10 en la historia.</flux:text>
                </a>
            @endcan
        </div>
    </div>
</x-layouts.app>
