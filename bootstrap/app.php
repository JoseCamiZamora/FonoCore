<?php

use App\Http\Middleware\AsegurarUsuarioActivo;
use App\Http\Middleware\CabecerasSeguridad;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        // Un usuario desactivado pierde la sesión abierta en su siguiente petición.
        $middleware->web(append: [AsegurarUsuarioActivo::class]);

        // Cabeceras de seguridad en toda respuesta: sin marcos de otros sitios, sin adivinar tipos, HSTS con HTTPS.
        $middleware->append(CabecerasSeguridad::class);

        // Un usuario con sesión que abre /login va al inicio de su área, no a "/".
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()->rutaDeInicio()));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
