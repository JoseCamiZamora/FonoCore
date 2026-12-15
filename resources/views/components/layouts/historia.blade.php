{{-- Historia clínica (HC-F3-01): sin el menú general, para dejar todo el ancho al formulario. Se sale con «← Agenda». --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 dark:bg-zinc-800">
        {{ $slot }}

        @fluxScripts
    </body>
</html>
