<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    /**
     * Send an email verification notification to the user.
     */
    public function sendVerification(): void
    {
        if (Auth::user()->hasVerifiedEmail()) {
            $this->redirectIntended(default: route(Auth::user()->rutaDeInicio(), absolute: false), navigate: true);

            return;
        }

        Auth::user()->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<div class="mt-4 flex flex-col gap-6">
    <div class="text-sm text-zinc-600 dark:text-zinc-300">
        Verifique su correo electrónico con el enlace que le acabamos de enviar.
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="text-sm font-medium text-green-700 dark:text-green-400">
            Le enviamos un nuevo enlace de verificación a su correo electrónico.
        </div>
    @endif

    <div class="flex flex-col items-center justify-between space-y-3">
        <flux:button wire:click="sendVerification" variant="primary" class="w-full">
            Reenviar correo de verificación
        </flux:button>

        <button
            wire:click="logout"
            type="submit"
            class="rounded-md text-sm text-accent-content underline focus:outline-hidden focus:ring-2 focus:ring-accent focus:ring-offset-2"
        >
            Cerrar sesión
        </button>
    </div>
</div>
