<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

/**
 * Perfil propio: solo el nombre. El correo es el usuario de ingreso y solo lo cambia el Super admin
 * en /admin/usuarios (decisión del 18 dic 2026).
 */
new class extends Component {
    public string $name = '';

    public function mount(): void
    {
        $this->name = Auth::user()->name;
    }

    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $user->fill(['name' => $validated['name']]);
        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout heading="Perfil" subheading="Actualice su nombre">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" label="Nombre" type="text" name="name" required autofocus autocomplete="name" />

            <div>
                <flux:input :value="auth()->user()->email" label="Correo electrónico" type="email" readonly disabled />
                <flux:text class="mt-2">Es su usuario para ingresar. Si necesita cambiarlo, pídaselo al administrador.</flux:text>
            </div>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full">Guardar</flux:button>
                </div>

                <x-action-message class="me-3" on="profile-updated">
                    Guardado.
                </x-action-message>
            </div>
        </form>
    </x-settings.layout>
</section>
