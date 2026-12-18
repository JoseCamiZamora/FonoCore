<?php

use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    public string $email = '';

    /**
     * Send a password reset link to the provided email address.
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::sendResetLink(['email' => mb_strtolower(trim($this->email))]);

        session()->flash('status', 'Si la cuenta existe, te enviaremos un enlace para restablecer la contraseña.');
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Recuperar contraseña" description="Escriba su correo y le enviaremos un enlace para restablecerla." />

    <!-- Session Status -->
    <x-auth-session-status :status="session('status')" />

    <form wire:submit="sendPasswordResetLink" class="flex flex-col gap-6">
        <!-- Email Address -->
        <div class="grid gap-2">
            <flux:input wire:model="email" label="Correo electrónico" type="email" name="email" required autofocus placeholder="correo@ejemplo.com" />
        </div>

        <flux:button variant="primary" type="submit" class="w-full">Enviar enlace</flux:button>
    </form>

    <div class="space-x-1 text-sm text-zinc-600 dark:text-zinc-300">
        O vuelva a
        <x-text-link href="{{ route('login') }}">iniciar sesión</x-text-link>
    </div>
</div>
