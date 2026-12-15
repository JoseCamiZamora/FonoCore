<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
| Primer ingreso (HC-F1-03): el usuario nuevo crea su contraseña con el enlace de bienvenida.
| Usa el broker "bienvenida" (config/auth.php), que vence más tarde que el de restablecer.
*/
new #[Layout('components.layouts.auth')] class extends Component {
    #[Locked]
    public string $token = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = request()->string('email');
    }

    public function crearContrasena(): void
    {
        $this->validate([
            'token' => ['required'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], attributes: ['email' => 'correo', 'password' => 'contraseña']);

        // Un usuario desactivado no puede usar su enlace (no podría entrar igual).
        $inactivo = User::where('email', $this->email)->where('activo', false)->exists();

        $estado = $inactivo ? Password::InvalidToken : Password::broker('bienvenida')->reset(
            $this->only('email', 'password', 'password_confirmation', 'token'),
            function (User $usuario) {
                $usuario->forceFill([
                    'password' => $this->password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $usuario->email_verified_at ?? now(),
                ])->save();

                event(new PasswordReset($usuario));
            }
        );

        if ($estado !== Password::PasswordReset) {
            $this->addError('email', 'El enlace no es válido o ya venció. Pídale al administrador uno nuevo.');

            return;
        }

        Session::flash('status', 'Tu contraseña quedó creada. Ya puedes iniciar sesión.');
        $this->redirectRoute('login', navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Cree su contraseña" description="Es su primer ingreso a FonoCore." />

    <form wire:submit="crearContrasena" class="flex flex-col gap-6">
        <flux:input wire:model="email" label="Correo electrónico" type="email" required autocomplete="email" readonly />

        <flux:input
            wire:model="password"
            label="Contraseña"
            type="password"
            required
            autocomplete="new-password"
            viewable
            description:trailing="Mínimo 12 caracteres, con mayúsculas, minúsculas, números y símbolos."
        />

        <flux:input wire:model="password_confirmation" label="Confirme la contraseña" type="password" required autocomplete="new-password" viewable />

        <flux:button type="submit" variant="primary" class="w-full">Crear contraseña</flux:button>
    </form>
</div>
