<?php

use App\Actions\Admin\Profesionales\GuardarProfesional;
use App\Enums\Rol;
use App\Livewire\Admin\Profesionales\GestionProfesionales;
use App\Models\Profesional;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    Storage::fake('local');
});

function doctora(string $nombre = 'Doctora Uno'): User
{
    return User::factory()->create(['name' => $nombre])->assignRole(Rol::Profesional->value);
}

function adminDeProfesionales(): User
{
    return User::factory()->create()->assignRole(Rol::SuperAdmin->value);
}

describe('GuardarProfesional', function () {
    it('guarda registro, especialidad y firma en disco privado con su SHA-256', function () {
        $firma = UploadedFile::fake()->image('firma.png', 300, 100);

        $profesional = app(GuardarProfesional::class)(doctora(), ['registro_profesional' => ' RP-123 ', 'especialidad' => 'Fonoaudiología'], $firma);

        expect($profesional->refresh())
            ->registro_profesional->toBe('RP-123')
            ->firma_sha256->toBe(hash_file('sha256', $firma->getRealPath()))
            ->and($profesional->datosCompletos())->toBeTrue();
        Storage::disk('local')->assertExists($profesional->firma_ruta);
        expect($profesional->firma_ruta)->toStartWith('firmas/');
    });

    it('exige la firma la primera vez y conserva la anterior al cambiarla', function () {
        $usuario = doctora();
        $datos = ['registro_profesional' => 'RP-1', 'especialidad' => 'Fonoaudiología'];

        expect(fn () => app(GuardarProfesional::class)($usuario, $datos))->toThrow(ValidationException::class);

        $primera = app(GuardarProfesional::class)($usuario, $datos, UploadedFile::fake()->image('a.png'))->firma_ruta;
        $segunda = app(GuardarProfesional::class)($usuario, $datos, UploadedFile::fake()->image('b.png'))->firma_ruta;
        app(GuardarProfesional::class)($usuario, ['registro_profesional' => 'RP-2', 'especialidad' => 'Fonoaudiología']);

        expect($primera)->not->toBe($segunda)
            ->and(Profesional::where('usuario_id', $usuario->id)->sole()->firma_ruta)->toBe($segunda);
        Storage::disk('local')->assertExists([$primera, $segunda]);
    });

    it('rechaza archivos que no son imagen y usuarios que no diligencian la HC', function () {
        $registrador = User::factory()->create()->assignRole(Rol::Registrador->value);
        $datos = ['registro_profesional' => 'RP-1', 'especialidad' => 'Fonoaudiología'];

        expect(fn () => app(GuardarProfesional::class)(doctora(), $datos, UploadedFile::fake()->create('firma.pdf', 10, 'application/pdf')))
            ->toThrow(ValidationException::class)
            ->and(fn () => app(GuardarProfesional::class)($registrador, $datos, UploadedFile::fake()->image('f.png')))
            ->toThrow(ValidationException::class);
    });
});

describe('pantalla', function () {
    it('solo la abre quien administra profesionales', function (Rol $rol, int $estado) {
        $this->actingAs(User::factory()->create()->assignRole($rol->value))
            ->get(route('admin.profesionales.index'))
            ->assertStatus($estado);
    })->with([
        'super admin' => [Rol::SuperAdmin, 200],
        'registrador' => [Rol::Registrador, 403],
        'profesional' => [Rol::Profesional, 403],
    ]);

    it('lista a quienes diligencian la HC y guarda sus datos con la firma', function () {
        $doctora = doctora('Doctora Uno');
        User::factory()->create(['name' => 'Solo Registrador'])->assignRole(Rol::Registrador->value);

        Livewire::actingAs(adminDeProfesionales())
            ->test(GestionProfesionales::class)
            ->assertSee('Doctora Uno')
            ->assertSee('Sin datos')
            ->assertDontSee('Solo Registrador')
            ->call('elegir', $doctora->id)
            ->assertSet('especialidad', 'Fonoaudiología')
            ->set('registro_profesional', 'RP-555')
            ->set('firma', UploadedFile::fake()->image('firma.png'))
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSee('Completos');

        expect($doctora->profesional()->sole()->registro_profesional)->toBe('RP-555');
    });

    it('muestra el error si falta la firma', function () {
        $doctora = doctora();

        Livewire::actingAs(adminDeProfesionales())
            ->test(GestionProfesionales::class)
            ->call('elegir', $doctora->id)
            ->set('registro_profesional', 'RP-1')
            ->call('guardar')
            ->assertHasErrors('firma');
    });

    it('desactiva y reactiva a la profesional sin borrarla', function () {
        $profesional = Profesional::factory()->create(['usuario_id' => doctora()->id]);

        $pantalla = Livewire::actingAs(adminDeProfesionales())
            ->test(GestionProfesionales::class)
            ->call('elegir', $profesional->usuario_id)
            ->call('cambiarEstado', false);
        expect($profesional->refresh()->activo)->toBeFalse();

        $pantalla->call('cambiarEstado', true);
        expect($profesional->refresh()->activo)->toBeTrue();
    });
});

describe('firma en disco privado', function () {
    it('la sirve solo al administrador y a la propia profesional', function () {
        $doctora = doctora();
        $profesional = app(GuardarProfesional::class)($doctora, ['registro_profesional' => 'RP-1', 'especialidad' => 'Fonoaudiología'], UploadedFile::fake()->image('f.png'));
        $otraDoctora = doctora('Doctora Dos');
        $registrador = User::factory()->create()->assignRole(Rol::Registrador->value);

        $this->actingAs(adminDeProfesionales())->get(route('archivos.firma', $profesional))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($doctora)->get(route('archivos.firma', $profesional))->assertOk();
        $this->actingAs($otraDoctora)->get(route('archivos.firma', $profesional))->assertForbidden();
        $this->actingAs($registrador)->get(route('archivos.firma', $profesional))->assertForbidden();
        auth()->logout();
        $this->get(route('archivos.firma', $profesional))->assertRedirect(route('login'));
    });
});
