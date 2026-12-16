<?php

use App\Actions\Consentimientos\RegistrarConsentimiento;
use App\Actions\Ordenes\CrearOrden;
use App\Enums\EstadoExamen;
use App\Enums\Permiso;
use App\Enums\Rol;
use App\Enums\TipoTextoLegal;
use App\Livewire\Registro\Consentimientos\ConsentimientoOrden;
use App\Livewire\Registro\Consentimientos\ConsentimientoPaciente;
use App\Models\Consentimiento;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\TextoLegal;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TextosLegalesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Firma única del paciente (decisión del 16 de diciembre de 2026): firma una vez y la heredan sus órdenes.
*/

beforeEach(function () {
    $this->seed([RolesYPermisosSeeder::class, TextosLegalesSeeder::class]);
    Storage::fake((string) config('registro.disco_archivos'));
    $this->registrador = User::factory()->create()->assignRole(Rol::Registrador->value);
    $this->paciente = Paciente::factory()->create(['fecha_nacimiento' => '1990-05-14']);
});

function pngDeFirmaUnica(): string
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

function firmarUnaVez(Paciente $paciente): void
{
    $textos = collect(TipoTextoLegal::cases())->mapWithKeys(fn ($tipo) => [$tipo->value => TextoLegal::vigente($tipo)->id])->all();

    app(RegistrarConsentimiento::class)($paciente, $textos, pngDeFirmaUnica(), test()->registrador);
}

/** Crea por la Acción una orden con los datos de una de fábrica. */
function crearOrdenPara(Paciente $paciente, array $cambios = []): Orden
{
    $modelo = Orden::factory()->conTamiz()->for(Paciente::factory()->create(['fecha_nacimiento' => '1990-05-14']), 'paciente')->create();
    $datos = collect($modelo->getAttributes())->except(['id', 'paciente_id', 'consecutivo'])->all();
    $datos['fecha'] = $modelo->fecha->format('Y-m-d');

    return app(CrearOrden::class)($paciente, $cambios + $datos + ['examenes' => $modelo->examenes()->pluck('tipo_examen_id')->all()]);
}

function publicarOtraVersion(): void
{
    TextoLegal::create([
        'tipo' => TipoTextoLegal::ConsentimientoExamen, 'version' => 2, 'titulo' => 'Consentimiento v2',
        'contenido' => 'Texto nuevo', 'sha256' => hash('sha256', 'Texto nuevo'), 'es_borrador' => false, 'publicado_en' => now(),
    ]);
}

it('el paciente firma una vez con una sola casilla y queda en solo lectura', function () {
    Livewire::actingAs($this->registrador)->test(ConsentimientoPaciente::class, ['paciente' => $this->paciente])
        ->assertSee('He leído y acepto el consentimiento informado, y autorizo el tratamiento de mis datos personales.')
        ->call('registrar', pngDeFirmaUnica())
        ->assertHasErrors(['aceptados.consentimiento_examen', 'aceptados.autorizacion_datos'])
        ->set('aceptados', ['consentimiento_examen' => true, 'autorizacion_datos' => true])
        ->call('registrar', pngDeFirmaUnica())
        ->assertHasNoErrors()
        ->assertRedirect(route('pacientes.editar', ['paciente' => $this->paciente, 'seccion' => 'ordenes']));

    expect($this->paciente->firmaVigente())->toHaveCount(2)
        ->and($this->paciente->firmaVigente()->first()->audits()->where('user_id', $this->registrador->id)->exists())->toBeTrue();

    $this->get(route('pacientes.firma', $this->paciente))->assertOk()->assertSee('cubre sus órdenes')->assertDontSee('Registrar firma');
    $this->get(route('archivos.paciente.firma', $this->paciente))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get(route('pacientes.editar', $this->paciente))->assertSee('Firmó el '.now()->format('d/m/Y'));
});

it('cada orden nueva hereda la firma, con su versión y de dónde viene', function () {
    firmarUnaVez($this->paciente);
    $origen = $this->paciente->firmaVigente()->first();

    foreach ([crearOrdenPara($this->paciente), crearOrdenPara($this->paciente)] as $orden) {
        $copia = $orden->consentimientos()->orderBy('id')->first();

        expect($orden->tieneConsentimiento())->toBeTrue()
            ->and($copia->origen_id)->toBe($origen->id)
            ->and($copia->only(['texto_legal_id', 'firma_sha256', 'firma_ruta', 'firmante_documento', 'registrado_por']))
            ->toBe($origen->only(['texto_legal_id', 'firma_sha256', 'firma_ruta', 'firmante_documento', 'registrado_por']))
            ->and($copia->firmado_en->equalTo($origen->firmado_en))->toBeTrue();
    }
});

it('cubre las órdenes que ya tenía abiertas, no las cerradas', function () {
    $abierta = Orden::factory()->conTamiz()->for($this->paciente, 'paciente')->create();
    $cancelada = Orden::factory()->conTamiz()->for($this->paciente, 'paciente')->create();
    $cancelada->examenes()->update(['estado' => EstadoExamen::Cancelado, 'motivo_cancelacion' => 'Prueba']);

    firmarUnaVez($this->paciente);

    expect($abierta->fresh()->tieneConsentimiento())->toBeTrue()
        ->and($cancelada->fresh()->tieneConsentimiento())->toBeFalse();
});

it('firmar desde una orden también vale para las siguientes', function () {
    $orden = crearOrdenPara($this->paciente);
    expect($orden->tieneConsentimiento())->toBeFalse();

    Livewire::actingAs($this->registrador)->test(ConsentimientoOrden::class, ['paciente' => $this->paciente, 'orden' => $orden])
        ->assertSee('quedan cubiertas también sus próximas órdenes')
        ->set('aceptados', ['consentimiento_examen' => true, 'autorizacion_datos' => true])
        ->call('registrar', pngDeFirmaUnica())
        ->assertHasNoErrors();

    expect($orden->fresh()->tieneConsentimiento())->toBeTrue()
        ->and(crearOrdenPara($this->paciente)->tieneConsentimiento())->toBeTrue();
});

it('con una versión nueva del texto vuelve a firmar; lo anterior no cambia', function () {
    firmarUnaVez($this->paciente);
    $anterior = crearOrdenPara($this->paciente);

    publicarOtraVersion();
    expect($this->paciente->firmaVigente())->toBeEmpty();
    $nueva = crearOrdenPara($this->paciente);

    expect($nueva->tieneConsentimiento())->toBeFalse()
        ->and($anterior->fresh()->tieneConsentimiento())->toBeTrue();
});

it('con una versión nueva de un solo texto se puede volver a firmar', function () {
    firmarUnaVez($this->paciente);
    publicarOtraVersion();
    firmarUnaVez($this->paciente);

    expect($this->paciente->firmaVigente())->toHaveCount(2)
        ->and(crearOrdenPara($this->paciente)->tieneConsentimiento())->toBeTrue();
});

it('si la orden requiere acompañante no hereda: firma el acompañante en esa orden', function () {
    firmarUnaVez($this->paciente);

    $orden = crearOrdenPara($this->paciente, [
        'requiere_acompanante' => true, 'acompanante_nombre' => 'Rosa Ríos', 'acompanante_documento' => '52123456',
        'acompanante_parentesco' => 'Madre', 'acompanante_telefono' => '3105551234',
    ]);

    expect($orden->tieneConsentimiento())->toBeFalse();
    Livewire::actingAs($this->registrador)->test(ConsentimientoOrden::class, ['paciente' => $this->paciente, 'orden' => $orden])
        ->assertSee('Rosa Ríos')->assertDontSee('próximas órdenes');
});

it('un menor de edad no firma por sí mismo', function () {
    $menor = Paciente::factory()->create(['fecha_nacimiento' => now()->subYears(15)->format('Y-m-d')]);

    Livewire::actingAs($this->registrador)->test(ConsentimientoPaciente::class, ['paciente' => $menor])
        ->assertRedirect(route('pacientes.editar', $menor));

    expect(fn () => firmarUnaVez($menor))->toThrow(ValidationException::class, 'menor de edad')
        ->and(Consentimiento::count())->toBe(0);
});

it('no se firma dos veces la misma versión', function () {
    firmarUnaVez($this->paciente);

    expect(fn () => firmarUnaVez($this->paciente))->toThrow(ValidationException::class, 'ya firmó')
        ->and(Consentimiento::count())->toBe(2);
});

it('la abre solo quien ve al paciente', function (Rol $rol, int $estado) {
    firmarUnaVez($this->paciente);
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : [])->assignRole($rol->value);

    $this->actingAs($usuario)->get(route('pacientes.firma', $this->paciente))->assertStatus($estado);
    $this->actingAs($usuario)->get(route('archivos.paciente.firma', $this->paciente))->assertStatus($estado);
})->with([
    'registrador' => [Rol::Registrador, 200],
    'doctora' => [Rol::Profesional, 200],
    'super admin' => [Rol::SuperAdmin, 403],
    'empresa' => [Rol::Empresa, 403],
]);

it('la doctora también registra la firma', function () {
    $doctora = User::factory()->create()->assignRole(Rol::Profesional->value);

    Livewire::actingAs($doctora)->test(ConsentimientoPaciente::class, ['paciente' => $this->paciente])
        ->assertSee('Registrar firma')
        ->set('aceptados', ['consentimiento_examen' => true, 'autorizacion_datos' => true])
        ->call('registrar', pngDeFirmaUnica())
        ->assertHasNoErrors();

    expect($this->paciente->firmaVigente()->first()->registrado_por)->toBe($doctora->id)
        ->and($doctora->can('create', Orden::class))->toBeFalse();
});

it('no la registra quien solo puede ver pacientes', function () {
    $lector = User::factory()->create()->givePermissionTo(Permiso::VerPacientes->value);

    Livewire::actingAs($lector)->test(ConsentimientoPaciente::class, ['paciente' => $this->paciente])
        ->assertSee('Lo registra quien puede registrar pacientes')
        ->assertDontSee('Registrar firma')
        ->call('registrar', pngDeFirmaUnica())
        ->assertForbidden();
});

it('la base exige que cada firma sea de una orden o del paciente, no de los dos', function () {
    firmarUnaVez($this->paciente);
    $orden = Orden::factory()->create();

    expect(fn () => DB::table('consentimientos')->whereNotNull('paciente_id')->update(['orden_id' => $orden->id]))
        ->toThrow(QueryException::class);
});
