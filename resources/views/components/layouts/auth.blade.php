{{-- Pantallas de acceso: ingreso, crear y recuperar contraseña (maqueta aprobada el 15 dic 2026). --}}
@php
    $inicio = auth()->check() ? route(auth()->user()->rutaDeInicio()) : route('login');
    // Solo ilustra: no es de ningún paciente.
    $frecuencias = [250, 500, 1000, 2000, 3000, 4000, 6000];
    $ejemplo = [
        'derecho' => array_combine($frecuencias, [10, 10, 15, 15, 20, 30, 25]),
        'izquierdo' => array_combine($frecuencias, [15, 15, 10, 20, 30, 40, 35]),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-900">
        <div class="flex min-h-svh flex-col lg:grid lg:grid-cols-[1.2fr_1fr]">
            <div class="flex flex-col justify-between gap-6 bg-panel p-6 text-teal-950 lg:p-12 dark:text-teal-50">
                <a href="{{ $inicio }}" class="flex items-center gap-3 self-start" wire:navigate>
                    <x-app-logo-marca class="size-11 lg:size-12" />
                    <span class="flex flex-col">
                        <span class="text-xl font-semibold lg:text-2xl">FonoCore</span>
                        <span class="text-sm lg:hidden">Fonoaudiología ocupacional</span>
                    </span>
                </a>

                <div aria-hidden="true" class="hidden w-full max-w-lg rounded-xl bg-white p-4 lg:block [&>svg]:h-auto [&>svg]:w-full">
                    <x-audiograma :umbrales="$ejemplo" :frecuencias="$frecuencias" />
                </div>

                <p class="hidden max-w-md text-2xl leading-snug font-semibold lg:block">Historia clínica de fonoaudiología ocupacional</p>
            </div>

            <div class="flex flex-1 flex-col p-6 lg:p-10">
                <div class="flex justify-end">
                    <x-cambiar-tema />
                </div>
                <main class="mx-auto flex w-full max-w-sm flex-1 flex-col pt-4 lg:justify-center lg:pt-0">
                    {{ $slot }}
                </main>
            </div>
        </div>

        @fluxScripts
    </body>
</html>
