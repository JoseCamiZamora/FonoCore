<?php

use App\Enums\Permiso;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Middleware\PermissionMiddleware;

/*
| Prueba de arquitectura sobre routes/web.php: protege también las rutas que se agreguen
| en fases futuras. Si una ruta nueva rompe esta prueba, se corrige la ruta, no la prueba.
*/

/** Rutas propias de paquetes (assets de Livewire y Flux, disco local firmado, salud). */
const PREFIJOS_DE_PAQUETES = ['flux/', 'livewire-', 'livewire/', 'storage/', 'up'];

/** Rutas sin sesión permitidas a propósito (logout invalida la sesión si existe). */
const RUTAS_PUBLICAS = ['logout'];

/** Rutas de la propia cuenta: solo exigen sesión, sin permiso de área. */
const RUTAS_DE_CUENTA = ['settings', 'settings/*', 'confirm-password', 'verify-email', 'verify-email/*'];

/**
 * @return Collection<int, Route>
 */
function rutasDeLaAplicacion()
{
    return collect(app('router')->getRoutes()->getRoutes())
        ->reject(fn (Route $ruta) => Str::startsWith($ruta->uri(), PREFIJOS_DE_PAQUETES))
        ->values();
}

/**
 * @return list<string>
 */
function middlewareDe(Route $ruta): array
{
    return app('router')->gatherRouteMiddleware($ruta);
}

/**
 * Permisos que exige la ruta mediante PermissionMiddleware (vacío si no exige ninguno).
 *
 * @return list<string>
 */
function permisosExigidos(Route $ruta): array
{
    return collect(middlewareDe($ruta))
        ->filter(fn (string $m) => Str::startsWith($m, PermissionMiddleware::class.':'))
        ->flatMap(fn (string $m) => explode('|', Str::of($m)->after(':')->before(',')->toString()))
        ->values()
        ->all();
}

it('exige sesión (o invitado) en toda ruta de la aplicación, salvo las públicas declaradas', function () {
    $sinProteccion = rutasDeLaAplicacion()
        ->reject(fn (Route $ruta) => in_array($ruta->getName(), RUTAS_PUBLICAS, true))
        ->reject(fn (Route $ruta) => collect(middlewareDe($ruta))->contains(
            fn (string $m) => in_array($m, [Authenticate::class, RedirectIfAuthenticated::class], true)
                || Str::startsWith($m, Authenticate::class.':')
        ))
        ->map(fn (Route $ruta) => $ruta->uri())
        ->values()
        ->all();

    expect($sinProteccion)->toBe([]);
});

it('exige un permiso en toda ruta autenticada que no sea de la propia cuenta', function () {
    $sinPermiso = rutasDeLaAplicacion()
        ->filter(fn (Route $ruta) => in_array(Authenticate::class, middlewareDe($ruta), true))
        ->reject(fn (Route $ruta) => Str::is(RUTAS_DE_CUENTA, $ruta->uri()))
        ->filter(fn (Route $ruta) => permisosExigidos($ruta) === [])
        ->map(fn (Route $ruta) => $ruta->uri())
        ->values()
        ->all();

    expect($sinPermiso)->toBe([]);
});

it('exige solo el permiso clínico en las rutas de la historia clínica (hc.*)', function () {
    $rutasClinicas = rutasDeLaAplicacion()
        ->filter(fn (Route $ruta) => Str::startsWith((string) $ruta->getName(), 'hc.')
            || Str::startsWith($ruta->uri(), 'hc'));

    $malProtegidas = $rutasClinicas
        ->reject(fn (Route $ruta) => permisosExigidos($ruta) === [Permiso::VerHistoriaClinica->value]
            || permisosExigidos($ruta) === [Permiso::DiligenciarHistoriaClinica->value])
        ->map(fn (Route $ruta) => $ruta->uri())
        ->values()
        ->all();

    expect($malProtegidas)->toBe([]);
});

it('protege la administración y el portal con permisos que no son clínicos', function () {
    $permisosClinicos = [Permiso::VerHistoriaClinica->value, Permiso::DiligenciarHistoriaClinica->value];

    $conAccesoClinico = rutasDeLaAplicacion()
        ->filter(fn (Route $ruta) => Str::startsWith($ruta->uri(), ['admin', 'portal']))
        ->filter(fn (Route $ruta) => array_intersect(permisosExigidos($ruta), $permisosClinicos) !== [])
        ->map(fn (Route $ruta) => $ruta->uri())
        ->values()
        ->all();

    expect($conAccesoClinico)->toBe([]);
});
