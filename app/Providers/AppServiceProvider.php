<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Middleware\PermissionMiddleware;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurarContrasenas();

        // Las peticiones de Livewire (/livewire/update) vuelven a pasar por el permiso del grupo
        // de rutas donde vive el componente, no solo la carga inicial de la página.
        Livewire::addPersistentMiddleware([PermissionMiddleware::class]);
    }

    /**
     * Política única de contraseñas (Password::defaults()), usada al crear y al cambiar contraseñas.
     * En producción además se rechazan contraseñas que aparecen en filtraciones conocidas.
     */
    private function configurarContrasenas(): void
    {
        Password::defaults(function () {
            $regla = Password::min(12)->letters()->mixedCase()->numbers()->symbols();

            return $this->app->isProduction() ? $regla->uncompromised() : $regla;
        });
    }
}
