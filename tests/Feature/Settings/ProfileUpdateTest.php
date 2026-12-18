<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/settings/profile')->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Volt::test('settings.profile')
            ->set('name', 'Test User')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $this->assertEquals('Test User', $user->refresh()->name);
    }

    public function test_el_correo_no_se_cambia_desde_el_perfil(): void
    {
        $user = User::factory()->create(['email' => 'original@demo.local']);

        $this->actingAs($user);

        $this->get('/settings/profile')->assertOk()->assertSee('original@demo.local')->assertSee('pídaselo al administrador');

        // Aunque alguien mande el campo a mano, el componente no lo tiene ni lo guarda.
        try {
            Volt::test('settings.profile')->set('email', 'otro@demo.local')->call('updateProfileInformation');
        } catch (\Throwable) {
            // Livewire rechaza una propiedad que no existe.
        }

        $this->assertEquals('original@demo.local', $user->refresh()->email);
        $this->assertNotNull($user->email_verified_at);
    }
}
