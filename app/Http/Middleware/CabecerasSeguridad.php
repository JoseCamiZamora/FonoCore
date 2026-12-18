<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en cada respuesta web (revisión general del 18 de diciembre de 2026).
 *
 * - Ningún sitio puede mostrar FonoCore dentro de un marco (clickjacking).
 * - El navegador no adivina el tipo de un archivo ni manda la dirección completa a otros sitios.
 * - Cámara solo para la misma aplicación (foto del paciente); micrófono y ubicación, nunca.
 * - Con HTTPS, el navegador recuerda que solo debe entrar por HTTPS.
 *
 * No se fija una Content-Security-Policy completa: Livewire y Alpine evalúan expresiones en el navegador.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        $cabeceras = $respuesta->headers;
        $cabeceras->set('X-Frame-Options', 'DENY');
        $cabeceras->set('Content-Security-Policy', "frame-ancestors 'none'");
        $cabeceras->set('X-Content-Type-Options', 'nosniff');
        $cabeceras->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $cabeceras->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $cabeceras->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $respuesta;
    }
}
