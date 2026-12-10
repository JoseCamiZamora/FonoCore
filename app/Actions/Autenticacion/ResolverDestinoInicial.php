<?php

namespace App\Actions\Autenticacion;

use App\Enums\Area;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Decide a dónde va un usuario después de autenticarse.
 *
 * Respeta la URL a la que intentaba entrar (url.intended) solo si sus permisos la abren;
 * si no, lo lleva al inicio de su área. Así una empresa que entró por "/" no termina en un 403.
 * Devuelve null cuando el usuario no tiene acceso a ninguna área (sin rol asignado).
 */
class ResolverDestinoInicial
{
    public function __construct(private Router $router) {}

    public function __invoke(User $usuario): ?string
    {
        $area = Area::paraUsuario($usuario);
        $pretendida = session()->pull('url.intended');

        if ($area === null) {
            return null;
        }

        if (is_string($pretendida) && $this->puedeAbrir($usuario, $pretendida)) {
            return $pretendida;
        }

        return route($area->rutaInicio(), absolute: false);
    }

    /**
     * Comprueba los middleware "permission:" de la ruta destino contra el usuario.
     */
    private function puedeAbrir(User $usuario, string $url): bool
    {
        try {
            $ruta = $this->router->getRoutes()->match(Request::create($url));
        } catch (HttpException) {
            return false;
        }

        foreach ($ruta->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                continue;
            }

            $permisos = explode('|', Str::of($middleware)->after('permission:')->before(',')->toString());

            if (! $usuario->canAny($permisos)) {
                return false;
            }
        }

        return true;
    }
}
