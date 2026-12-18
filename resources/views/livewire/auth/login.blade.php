<?php

use App\Actions\Autenticacion\ResolverDestinoInicial;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    /**
     * Handle an incoming authentication request.
     */
    public function login(ResolverDestinoInicial $resolverDestino): void
    {
        // Los correos se guardan en minúscula: el celular suele poner la primera letra en mayúscula.
        $this->email = mb_strtolower(trim($this->email));

        $this->validate();

        $this->ensureIsNotRateLimited();

        $credenciales = ['email' => $this->email, 'password' => $this->password];

        // Solo entran los usuarios activos (plan §4.3).
        if (! Auth::attemptWhen($credenciales, fn (User $usuario) => $usuario->activo, $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            // Con la contraseña correcta se le dice por qué no entra; si no, el mensaje genérico
            // (no se revela qué correos existen).
            $intentado = Auth::guard('web')->getLastAttempted();
            $inactivo = $intentado instanceof User && ! $intentado->activo
                && Auth::guard('web')->getProvider()->validateCredentials($intentado, $credenciales);

            throw ValidationException::withMessages([
                'email' => $inactivo ? User::MENSAJE_INACTIVO : __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        $destino = $resolverDestino(Auth::user());

        if ($destino === null) {
            Auth::guard('web')->logout();
            Session::invalidate();
            Session::regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Su usuario no tiene un rol asignado. Comuníquese con el administrador.',
            ]);
        }

        Session::regenerate();

        $this->redirect($destino, navigate: true);
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Inicie sesión" description="Escriba su correo y su contraseña." />

    <!-- Session Status -->
    <x-auth-session-status :status="session('status')" />

    <form wire:submit="login" class="flex flex-col gap-6">
        <!-- Email Address -->
        <flux:input wire:model="email" label="Correo electrónico" type="email" name="email" required autofocus autocomplete="email" placeholder="correo@ejemplo.com" />

        <!-- Password -->
        <div class="relative">
            <flux:input
                wire:model="password"
                label="Contraseña"
                type="password"
                name="password"
                required
                autocomplete="current-password"
                viewable
            />

            @if (Route::has('password.request'))
                <x-text-link class="absolute right-0 top-0" href="{{ route('password.request') }}">
                    ¿Olvidó su contraseña?
                </x-text-link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" label="Recordarme en este equipo" />

        <div class="flex items-center justify-end">
            <flux:button variant="primary" type="submit" class="w-full">Iniciar sesión</flux:button>
        </div>
    </form>

    <flux:text class="text-sm">Si no tiene usuario, pídalo al administrador. La historia clínica es información reservada.</flux:text>
</div>
