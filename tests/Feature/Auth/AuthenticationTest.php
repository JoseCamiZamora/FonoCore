<?php

namespace Tests\Feature\Auth;

use App\Enums\Rol;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt as LivewireVolt;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $this->seed(RolesYPermisosSeeder::class);
        $user = User::factory()->create()->assignRole(Rol::Registrador->value);

        $response = LivewireVolt::test('auth.login')
            ->set('email', $user->email)
            ->set('password', 'password')
            ->call('login');

        $response
            ->assertHasNoErrors()
            ->assertRedirect(route('inicio', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_entra_aunque_escriba_el_correo_con_mayusculas_o_espacios(): void
    {
        $this->seed(RolesYPermisosSeeder::class);
        $user = User::factory()->create(['email' => 'persona@demo.local'])->assignRole(Rol::Registrador->value);

        LivewireVolt::test('auth.login')
            ->set('email', ' Persona@Demo.LOCAL ')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
