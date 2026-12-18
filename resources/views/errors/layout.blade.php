{{-- Páginas de error de FonoCore: sin base de datos ni Vite (deben verse aunque algo esté caído) y siempre con salida. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo') · FonoCore</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f6f8f8; color: #1f2a2a; }
        main { max-width: 28rem; padding: 2rem; text-align: center; }
        svg { width: 3rem; height: 3rem; color: #0b5f5f; }
        .codigo { font-size: .875rem; color: #5b6b6b; margin: 1rem 0 .25rem; }
        h1 { font-size: 1.375rem; margin: 0 0 .75rem; }
        p { line-height: 1.5; margin: 0 0 1.5rem; color: #3d4b4b; }
        a { display: inline-block; background: #0b5f5f; color: #fff; padding: .625rem 1.25rem; border-radius: .5rem; text-decoration: none; font-weight: 600; }
        a:focus-visible { outline: 3px solid #5fb3b3; outline-offset: 2px; }
        @media (prefers-color-scheme: dark) {
            body { background: #18201f; color: #e6eeee; }
            svg { color: #5fb3b3; } .codigo { color: #9fb0b0; } p { color: #c5d2d2; }
            a { background: #5fb3b3; color: #0b2a2a; }
        }
    </style>
</head>
<body>
    <main>
        <x-app-logo-icon />
        <div class="codigo">Error @yield('codigo')</div>
        <h1>@yield('titulo')</h1>
        <p>@yield('mensaje')</p>
        <a href="@yield('destino', '/')">@yield('boton', 'Volver al inicio')</a>
    </main>
</body>
</html>
