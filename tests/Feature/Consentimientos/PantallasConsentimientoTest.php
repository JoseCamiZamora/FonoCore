<?php

use App\Enums\Rol;
use App\Enums\TipoTextoLegal;
use App\Livewire\Registro\Consentimientos\ConsentimientoOrden;
use App\Livewire\Registro\Ordenes\OrdenesPaciente;
use App\Models\Consentimiento;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TextosLegalesSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, TextosLegalesSeeder::class]);
    Storage::fake((string) config('registro.disco_archivos'));
});

function usuarioDeConsentimientoEnPantalla(Rol $rol = Rol::Registrador): User
{
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : []);

    return $usuario->assignRole($rol->value);
}

/** Firma PNG con trazo, en data-URI. */
function firmaPngEnPantalla(): string
{
    $imagen = imagecreatetruecolor(600, 200);
    imagesavealpha($imagen, true);
    imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 255, 255, 255, 127));
    imagesetthickness($imagen, 3);
    imageline($imagen, 40, 150, 500, 50, imagecolorallocate($imagen, 20, 30, 40));
    ob_start();
    imagepng($imagen);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

function rutaConsentimiento(Orden $orden): string
{
    return route('pacientes.ordenes.consentimiento', ['paciente' => $orden->paciente_id, 'orden' => $orden]);
}

describe('acceso', function () {
    it('abre el consentimiento a quien ve la orden', function (Rol $rol, int $estado) {
        $this->actingAs(usuarioDeConsentimientoEnPantalla($rol))
            ->get(rutaConsentimiento(Orden::factory()->create()))
            ->assertStatus($estado);
    })->with([
        'registrador' => [Rol::Registrador, 200],
        'doctora' => [Rol::Profesional, 200],
        'super admin' => [Rol::SuperAdmin, 403],
        'empresa' => [Rol::Empresa, 403],
    ]);

    it('no abre la orden de otro paciente con la ruta de este', function () {
        $orden = Orden::factory()->create();
        $otro = Paciente::factory()->create();

        $this->actingAs(usuarioDeConsentimientoEnPantalla())
            ->get(route('pacientes.ordenes.consentimiento', ['paciente' => $otro, 'orden' => $orden]))
            ->assertNotFound();
    });

    it('la firma solo la descarga quien puede ver la orden', function (Rol $rol, int $estado) {
        $orden = Orden::factory()->create();
        Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->set('aceptados.consentimiento_examen', true)
            ->set('aceptados.autorizacion_datos', true)
            ->call('registrar', firmaPngEnPantalla());

        $respuesta = $this->actingAs(usuarioDeConsentimientoEnPantalla($rol))
            ->get(route('archivos.consentimiento.firma', $orden))
            ->assertStatus($estado);

        if ($estado === 200) {
            expect($respuesta->headers->get('Content-Type'))->toBe('image/png');
        }
    })->with([
        'registrador' => [Rol::Registrador, 200],
        'doctora' => [Rol::Profesional, 200],
        'super admin' => [Rol::SuperAdmin, 403],
        'empresa' => [Rol::Empresa, 403],
    ]);
});

describe('firmar', function () {
    it('muestra los dos textos vigentes, el aviso de borrador y quién firma', function () {
        $orden = Orden::factory()->create();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->assertSee('Consentimiento informado para la evaluación fonoaudiológica')
            ->assertSee('Autorización de tratamiento de datos personales')
            ->assertSee('Texto de prueba (borrador)')
            ->assertSee('Firma el paciente')
            ->assertSee($orden->paciente->nombre_completo)
            ->assertSee('Registrar firma');
    });

    it('registra la firma con las dos casillas y vuelve en solo lectura', function () {
        $orden = Orden::factory()->create();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->set('aceptados.consentimiento_examen', true)
            ->set('aceptados.autorizacion_datos', true)
            ->call('registrar', firmaPngEnPantalla())
            ->assertHasNoErrors()
            ->assertRedirect(rutaConsentimiento($orden));

        expect($orden->fresh()->tieneConsentimiento())->toBeTrue();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla(Rol::Profesional))
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->assertSee('Solo lectura')
            ->assertSee('Aceptó la versión 1')
            ->assertSee('Autorizó la versión 1')
            ->assertDontSee('Registrar firma');
    });

    it('sin aceptar o sin firma no registra y lo dice bajo cada campo', function () {
        $orden = Orden::factory()->create();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->set('aceptados.consentimiento_examen', true)
            ->call('registrar', firmaPngEnPantalla())
            ->assertHasErrors(['aceptados.autorizacion_datos'])
            ->set('aceptados.autorizacion_datos', true)
            ->call('registrar', '')
            ->assertHasErrors(['firma'])
            ->assertHasNoErrors(['aceptados.autorizacion_datos']);

        expect(Consentimiento::count())->toBe(0);
    });

    it('acepta la versión que se mostró: no se puede cambiar desde el navegador', function () {
        $orden = Orden::factory()->create();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->set('textosMostrados', ['consentimiento_examen' => 999]);
    })->throws(CannotUpdateLockedPropertyException::class);

    it('la doctora ve el consentimiento pendiente pero no lo registra', function () {
        $orden = Orden::factory()->create();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla(Rol::Profesional))
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->assertSee('Lo registra el Registrador')
            ->assertDontSee('Registrar firma')
            ->call('registrar', firmaPngEnPantalla())
            ->assertForbidden();
    });

    it('firma el acompañante cuando la orden lo requiere', function () {
        $orden = Orden::factory()->create([
            'requiere_acompanante' => true,
            'acompanante_nombre' => 'Rosa Ríos',
            'acompanante_documento' => '52123456',
            'acompanante_parentesco' => 'Madre',
            'acompanante_telefono' => '3105551234',
        ]);

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->assertSee('Firma el acompañante')
            ->assertSee('Rosa Ríos');
    });

    it('avisa que en producción no se puede firmar un borrador', function () {
        config(['consentimientos.permitir_borrador' => false]);
        $orden = Orden::factory()->create();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->assertSee('En este entorno no se puede firmar un borrador.')
            ->set('aceptados.consentimiento_examen', true)
            ->set('aceptados.autorizacion_datos', true)
            ->call('registrar', firmaPngEnPantalla())
            ->assertHasErrors(['aceptados.consentimiento_examen']);
    });
});

describe('ficha del paciente', function () {
    it('muestra Pendiente con «Firmar» y, ya firmado, la fecha con «Ver»', function () {
        $orden = Orden::factory()->create();
        $registrador = usuarioDeConsentimientoEnPantalla();

        Livewire::actingAs($registrador)
            ->test(OrdenesPaciente::class, ['paciente' => $orden->paciente])
            ->assertSee('Pendiente')
            ->assertSee('Firmar');

        Livewire::actingAs($registrador)
            ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
            ->set('aceptados.consentimiento_examen', true)
            ->set('aceptados.autorizacion_datos', true)
            ->call('registrar', firmaPngEnPantalla());

        Livewire::actingAs($registrador)
            ->test(OrdenesPaciente::class, ['paciente' => $orden->paciente])
            ->assertSee('Firmado '.now()->format('d/m/Y'))
            ->assertDontSee('Pendiente');
    });

    it('a la doctora no le ofrece «Firmar»', function () {
        $orden = Orden::factory()->create();

        Livewire::actingAs(usuarioDeConsentimientoEnPantalla(Rol::Profesional))
            ->test(OrdenesPaciente::class, ['paciente' => $orden->paciente])
            ->assertSee('Pendiente')
            ->assertDontSee('Firmar');
    });
});

it('cada documento queda en la auditoría', function () {
    $orden = Orden::factory()->create();

    Livewire::actingAs(usuarioDeConsentimientoEnPantalla())
        ->test(ConsentimientoOrden::class, ['paciente' => $orden->paciente, 'orden' => $orden])
        ->set('aceptados.consentimiento_examen', true)
        ->set('aceptados.autorizacion_datos', true)
        ->call('registrar', firmaPngEnPantalla());

    foreach (TipoTextoLegal::cases() as $tipo) {
        expect(Consentimiento::where('tipo', $tipo->value)->sole()->audits()->exists())->toBeTrue();
    }
});
