<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky stashable class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route(auth()->user()->rutaDeInicio()) }}" class="mr-5 flex items-center space-x-2" wire:navigate>
                <x-app-logo class="size-8" href="#"></x-app-logo>
            </a>

            <flux:navlist variant="outline">
                @php($areaInterna = \App\Enums\Area::Interna->permiteA(auth()->user()))

                @if ($areaInterna)
                    <flux:navlist.item icon="home" :href="route('inicio')" :current="request()->routeIs('inicio')" wire:navigate>Inicio</flux:navlist.item>

                    @can('viewAny', \App\Models\Cita::class)
                        <flux:navlist.item icon="calendar-days" :href="route('agenda.index')" :current="request()->routeIs('agenda.index', 'agenda.disponibilidad')" wire:navigate>Agenda</flux:navlist.item>
                    @endcan

                    @can('viewAny', \App\Models\Paciente::class)
                        <flux:navlist.item icon="user-group" :href="route('pacientes.index')" :current="request()->routeIs('pacientes.*')" wire:navigate>Pacientes</flux:navlist.item>
                    @endcan

                    @can('viewAny', \App\Models\Empresa::class)
                        <flux:navlist.item icon="building-office-2" :href="route('empresas.index')" :current="request()->routeIs('empresas.*')" wire:navigate>Empresas</flux:navlist.item>
                    @endcan

                    @can('viewAny', \App\Models\Cita::class)
                        {{-- Lo que no es de todos los días. Queda abierto al estar en una de sus pantallas. --}}
                        <flux:navlist.group heading="Consultas" expandable :expanded="request()->routeIs('agenda.pendientes', 'agenda.ordenes', 'reportes.examenes-cerrados')">
                            <flux:navlist.item icon="clipboard-document-list" :href="route('agenda.pendientes')" :current="request()->routeIs('agenda.pendientes')" wire:navigate>Pendientes</flux:navlist.item>
                            <flux:navlist.item icon="magnifying-glass" :href="route('agenda.ordenes')" :current="request()->routeIs('agenda.ordenes')" wire:navigate>Buscar órdenes</flux:navlist.item>
                            <flux:navlist.item icon="document-check" :href="route('reportes.examenes-cerrados')" :current="request()->routeIs('reportes.examenes-cerrados')" wire:navigate>Exámenes cerrados</flux:navlist.item>
                        </flux:navlist.group>
                    @endcan
                @endif

                @if (\App\Enums\Area::Administracion->permiteA(auth()->user()))
                    <flux:navlist.group heading="Configuración" class="mt-4">
                        <flux:navlist.item icon="shield-check" :href="route('admin.inicio')" :current="request()->routeIs('admin.inicio')" wire:navigate>Administración</flux:navlist.item>

                        @can('viewAny', \App\Models\User::class)
                            <flux:navlist.item icon="users" :href="route('admin.usuarios.index')" :current="request()->routeIs('admin.usuarios.*')" wire:navigate>Usuarios</flux:navlist.item>
                        @endcan

                        @can('viewAny', \App\Models\Profesional::class)
                            <flux:navlist.item icon="identification" :href="route('admin.profesionales.index')" :current="request()->routeIs('admin.profesionales.*')" wire:navigate>Profesionales</flux:navlist.item>
                        @endcan

                        @can('viewAny', \App\Models\Equipo::class)
                            <flux:navlist.item icon="wrench-screwdriver" :href="route('admin.equipos.index')" :current="request()->routeIs('admin.equipos.*')" wire:navigate>Equipos</flux:navlist.item>
                        @endcan

                        @can('viewAny', \App\Models\Empresa::class)
                            <flux:navlist.item icon="building-office-2" :href="route('admin.empresas.index')" :current="request()->routeIs('admin.empresas.*')" wire:navigate>Empresas</flux:navlist.item>
                        @endcan

                        @can(\App\Enums\Permiso::GestionarCatalogos->value)
                            <flux:navlist.item icon="list-bullet" :href="route('admin.catalogos.index')" :current="request()->routeIs('admin.catalogos.*')" wire:navigate>Catálogos</flux:navlist.item>
                        @endcan

                        @can('viewAny', \App\Models\EquivalenciaCie::class)
                            <flux:navlist.item icon="arrows-right-left" :href="route('admin.equivalencias-cie.index')" :current="request()->routeIs('admin.equivalencias-cie.*')" wire:navigate>Equivalencias CIE</flux:navlist.item>
                        @endcan

                        @can('viewAny', \OwenIt\Auditing\Models\Audit::class)
                            <flux:navlist.item icon="eye" :href="route('admin.auditoria.index')" :current="request()->routeIs('admin.auditoria.*')" wire:navigate>Auditoría</flux:navlist.item>
                        @endcan
                    </flux:navlist.group>
                @endif

                @if (\App\Enums\Area::Portal->permiteA(auth()->user()))
                    <flux:navlist.item icon="building-office" :href="route('portal.inicio')" :current="request()->routeIs('portal.*')" wire:navigate>Portal de empresa</flux:navlist.item>
                @endif
            </flux:navlist>

            <flux:spacer />

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />

                <flux:menu class="w-[220px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Ajustes</flux:menu.item>
                        <x-cambiar-tema menu />
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Ajustes</flux:menu.item>
                        <x-cambiar-tema menu />
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>
