<?php

namespace App\Providers;

use App\Models\Catalogos\Catalogo;
use App\Policies\AuditoriaPolicy;
use App\Policies\CatalogoPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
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
        $this->registrarPolicies();

        // Las peticiones de Livewire (/livewire/update) vuelven a pasar por el permiso del grupo
        // de rutas donde vive el componente, no solo la carga inicial de la página.
        Livewire::addPersistentMiddleware([PermissionMiddleware::class]);
    }

    /**
     * Policies que el descubrimiento automático de Laravel no encuentra solo
     * (User → UserPolicy sí lo encuentra por convención de nombres).
     *
     * No se registra ningún Gate::before que conceda todo al Super admin: no debe ver
     * contenido clínico (CLAUDE.md, regla 6). Lo fija tests/Feature/Autorizacion/PoliciesTest.php.
     */
    private function registrarPolicies(): void
    {
        // Una sola Policy para todos los catálogos: Gate la aplica a cada subclase de Catalogo.
        Gate::policy(Catalogo::class, CatalogoPolicy::class);
        Gate::policy(Audit::class, AuditoriaPolicy::class);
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
