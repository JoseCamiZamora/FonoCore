<?php

use App\Actions\Examenes\PublicarPlantillas;
use App\Enums\Rol;
use App\Exports\AuditoriaExport;
use App\Livewire\Admin\Auditoria;
use App\Models\Catalogos\Recomendacion;
use App\Models\Empresa;
use App\Models\Examen;
use App\Models\Paciente;
use App\Models\RecomendacionExamen;
use App\Models\User;
use App\Support\Auditoria\FilasAuditoria;
use App\Support\Auditoria\FiltroAuditoria;
use App\Support\Auditoria\PresentacionAuditoria;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * HC-F5-06: auditoría para el Super admin (decisiones del 17 de diciembre de 2026). Nunca muestra contenido clínico ni
 * datos personales del paciente, ni en la pantalla ni en el Excel.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
    app(PublicarPlantillas::class)();
    $this->travelTo('2026-12-15 10:00:00');
    config(['ips' => ['razon_social' => 'Fono IPS', 'nit' => '900111222', 'codigo_habilitacion' => '1', 'direccion' => 'Calle 1', 'telefono' => '1', 'correo' => null, 'logo' => null]]);

    $this->admin = User::factory()->create(['name' => 'Marta Admin'])->assignRole(Rol::SuperAdmin->value);
    $this->profesional = profesionalConFirma();
    $this->actingAs($this->profesional->usuario);
});

/** Todo lo que muestra la auditoría con estos filtros, en un solo texto. */
function textoDeAuditoria(array $filtros = []): string
{
    return (string) json_encode(FilasAuditoria::de(FiltroAuditoria::desde($filtros)->consulta()->get()), JSON_UNESCAPED_UNICODE);
}

it('solo la abre quien tiene el permiso de auditoría, también el Excel', function (Rol $rol, int $estado) {
    $usuario = User::factory()->create($rol === Rol::Empresa ? ['empresa_id' => Empresa::factory()->create()->id] : [])->assignRole($rol->value);

    $this->actingAs($usuario)->get(route('admin.auditoria.index'))->assertStatus($estado);
    $this->actingAs($usuario)->get(route('admin.auditoria.excel'))->assertStatus($estado);
})->with([
    'super admin' => [Rol::SuperAdmin, 200],
    'doctora' => [Rol::Profesional, 403],
    'registrador' => [Rol::Registrador, 403],
    'empresa' => [Rol::Empresa, 403],
]);

it('no muestra datos clínicos ni personales del paciente, aunque estén en la tabla', function () {
    $lavado = Recomendacion::where('codigo', 'tamiz_lavado_oido')->sole();
    $examen = historiaCerrada('tamiz', $this->profesional, [], ['recomendaciones' => [(string) $lavado->id]]);
    $paciente = $examen->orden->paciente;
    // Nombre y documento fijos: uno al azar como «Eva» aparece dentro de «Evaluación» y la prueba fallaría sin razón.
    $paciente->update(['primer_nombre' => 'Nombresecreto', 'numero_documento' => '1098765432', 'telefono' => '300 555 0101', 'direccion' => 'Calle Secreta 9']);

    // Un registro viejo, de antes de ocultar las recomendaciones (la tabla no se puede corregir: es de solo inserción).
    DB::table('auditoria')->insert([
        'user_type' => User::class, 'user_id' => $this->profesional->usuario_id, 'event' => 'created',
        'auditable_type' => RecomendacionExamen::class, 'auditable_id' => 999, 'old_values' => '[]',
        'new_values' => json_encode(['nombre' => 'Lavado de oído por especialista', 'recomendacion_id' => $lavado->id]), 'created_at' => now(),
    ]);

    // Los catálogos (configuración) sí muestran sus nombres: un código CIE o una recomendación posible no es de nadie.
    $grupos = ['historias', 'pacientes', 'ordenes', 'documentos'];
    $texto = implode(' ', array_map(fn (string $g) => textoDeAuditoria(['grupo' => $g]), $grupos));
    $excel = implode(' ', array_map(fn (string $g) => (string) json_encode((new AuditoriaExport(FiltroAuditoria::desde(['grupo' => $g])))->array(), JSON_UNESCAPED_UNICODE), $grupos));

    foreach (['SECRETO', 'Lavado de oído', '300 555 0101', 'Calle Secreta', $paciente->primer_nombre, $paciente->numero_documento, 'AB37', 'H833'] as $reservado) {
        expect($texto)->not->toContain($reservado)
            ->and($excel)->not->toContain($reservado);
    }

    expect($texto)->toContain('Cerró')->toContain('Reservado')->toContain('Documento terminado en '.substr($paciente->numero_documento, -4))
        ->and(textoDeAuditoria(['grupo' => 'historias']))->toContain('Recomendación de la historia');
});

it('los catálogos de la orden y del examen salen con su nombre, no con su número', function () {
    $examen = historiaCerrada('voz', $this->profesional);

    $campos = collect(FilasAuditoria::de(FiltroAuditoria::desde([])->consulta()->get()))
        ->flatMap(fn (array $fila) => $fila['campos'])
        ->mapWithKeys(fn (array $campo) => [$campo['campo'] => $campo['despues']]);

    expect($campos['Fuente exposicion'])->toBe($examen->orden->fuenteExposicion->nombre)
        ->and($campos['Enfasis'])->toBe($examen->enfasis->nombre);
});

it('incluye las descargas de certificados, y filtra por acción, tipo y orden', function () {
    $examen = historiaCerrada('voz', $this->profesional);
    $otra = historiaCerrada('voz', $this->profesional);
    $certificado = $examen->documentos()->where('tipo', 'certificado')->sole();
    $empresa = $examen->orden->empresaConvenio;
    $usuarioEmpresa = User::factory()->create(['name' => 'Empresa Textiles', 'empresa_id' => $empresa->id])->assignRole(Rol::Empresa->value);
    DB::table('descargas_certificado')->insert(['documento_id' => $certificado->id, 'usuario_id' => $usuarioEmpresa->id, 'empresa_id' => $empresa->id, 'descargado_en' => now()]);

    $descargas = FilasAuditoria::de(FiltroAuditoria::desde(['accion' => 'descargo'])->consulta()->get());
    expect($descargas)->toHaveCount(1)
        ->and($descargas[0])->toMatchArray(['quien' => 'Empresa Textiles', 'accion' => 'Descargó', 'en_que' => 'Certificado de la empresa', 'referencia' => 'Evaluación Ocupacional de la Voz · Orden '.$examen->orden->numero]);

    $deLaOrden = FilasAuditoria::de(FiltroAuditoria::desde(['orden' => (string) $examen->orden->consecutivo])->consulta()->get());
    expect($deLaOrden)->not->toBeEmpty()
        ->and(collect($deLaOrden)->pluck('referencia')->filter()->every(fn (string $r) => str_contains($r, $examen->orden->numero)))->toBeTrue()
        ->and(collect($deLaOrden)->pluck('referencia')->contains(fn (string $r) => str_contains($r, $otra->orden->numero)))->toBeFalse();

    expect(FiltroAuditoria::desde(['grupo' => 'pacientes'])->consulta()->get()->pluck('tipo')->unique()->all())->toEqualCanonicalizing([Paciente::class]);
});

it('los cambios del examen salen como «Examen»: agendarlo no es tocar la historia clínica', function () {
    expect(PresentacionAuditoria::tipo(Examen::class))->toBe(['Examen', 'historias']);
});

it('la pantalla filtra, abre el detalle y valida las fechas', function () {
    historiaCerrada('tamiz', $this->profesional);

    $pantalla = Livewire::actingAs($this->admin)->test(Auditoria::class)
        ->assertSee('Auditoría')
        ->assertSeeHtml('>Examen<')
        ->assertSee('Exportar a Excel');

    $pantalla->set('accion', 'creo')->set('grupo', 'configuracion')->call('buscar')
        ->assertSee('Usuario')
        ->assertDontSeeHtml('>Examen<');

    $pantalla->set('desde', '2026-12-20')->set('hasta', '2026-12-01')->call('buscar')->assertHasErrors('hasta');
});

it('el Excel trae lo filtrado', function () {
    historiaCerrada('tamiz', $this->profesional);

    $this->actingAs($this->admin)->get(route('admin.auditoria.excel', ['grupo' => 'historias']))
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=auditoria-2026-12-15.xlsx');

    $this->actingAs($this->admin)->get(route('admin.auditoria.excel', ['accion' => 'inventada']))->assertSessionHasErrors('accion');
});

it('un Excel que pasaría del máximo de renglones no se arma: vuelve a la pantalla y pide acotar', function () {
    // Un renglón por campo cambiado: un solo registro con más campos que el máximo basta.
    $campos = collect(range(0, AuditoriaExport::MAXIMO_RENGLONES))->mapWithKeys(fn (int $i) => ["campo_{$i}" => 'x'])->all();
    DB::table('auditoria')->insert([
        'user_type' => User::class, 'user_id' => $this->admin->id, 'event' => 'updated', 'auditable_type' => User::class,
        'auditable_id' => $this->admin->id, 'old_values' => '[]', 'new_values' => json_encode($campos), 'created_at' => now(),
    ]);

    $this->actingAs($this->admin)->get(route('admin.auditoria.excel'))
        ->assertRedirect(route('admin.auditoria.index'))
        ->assertSessionHas('aviso', fn (string $aviso) => str_contains($aviso, 'Acote las fechas'));

    $this->actingAs($this->admin)->get(route('admin.auditoria.index'))->assertSee('Acote las fechas');
});
