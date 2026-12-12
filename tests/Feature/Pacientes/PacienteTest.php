<?php

use App\Models\Empresa;
use App\Models\Paciente;
use App\Support\Auditoria\DatoReservado;
use Database\Factories\PacienteFactory;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
| Reglas que la base de datos garantiza por sí sola (HC-F1-04, plan §4.2), aunque alguien
| se salte las Acciones.
*/

it('no permite dos pacientes con el mismo tipo y número de documento', function () {
    $paciente = Paciente::factory()->create(['numero_documento' => '1032456789']);

    expect(fn () => Paciente::factory()->create([
        'tipo_documento_id' => $paciente->tipo_documento_id,
        'numero_documento' => '1032456789',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('permite el mismo número con otro tipo de documento', function () {
    Paciente::factory()->create(['numero_documento' => '1032456789']);

    $otro = Paciente::factory()->create([
        'tipo_documento_id' => PacienteFactory::tipoDocumento('TI')->id,
        'numero_documento' => '1032456789',
    ]);

    expect($otro->exists)->toBeTrue();
});

it('exige empresa actual o la marca de Independiente, pero no las dos', function (bool $conEmpresa, bool $independiente, bool $valido) {
    $crear = fn () => Paciente::factory()->create([
        'empresa_id' => $conEmpresa ? Empresa::factory()->create()->id : null,
        'es_independiente' => $independiente,
    ]);

    $valido ? expect($crear()->exists)->toBeTrue() : expect($crear)->toThrow(QueryException::class, 'pacientes_empresa_o_independiente_check');
})->with([
    'solo empresa' => [true, false, true],
    'solo independiente' => [false, true, true],
    'ninguna' => [false, false, false],
    'las dos' => [true, true, false],
]);

it('no deja marcar como completo un registro al que le falta un obligatorio', function (string $columna) {
    $paciente = Paciente::factory()->create();

    expect(fn () => DB::table('pacientes')->where('id', $paciente->id)->update([$columna => null]))
        ->toThrow(QueryException::class, 'pacientes_registro_completo_check');
})->with(['foto_ruta', 'sexo_id', 'nacionalidad_id', 'fecha_nacimiento', 'municipio_id', 'direccion', 'zona', 'telefono', 'eps_id']);

it('admite registros incompletos (importación por Excel) marcados como tales', function () {
    $paciente = Paciente::factory()->create();

    DB::table('pacientes')->where('id', $paciente->id)->update(['registro_completo' => false, 'foto_ruta' => null, 'eps_id' => null]);

    expect($paciente->fresh()->registro_completo)->toBeFalse();
});

it('solo admite el certificado de discapacidad si la discapacidad está marcada', function () {
    $paciente = Paciente::factory()->create();

    expect(fn () => DB::table('pacientes')->where('id', $paciente->id)->update(['certificado_discapacidad_ruta' => 'x.pdf']))
        ->toThrow(QueryException::class, 'pacientes_certificado_discapacidad_check');
});

it('solo admite zona urbana o rural', function () {
    $paciente = Paciente::factory()->create();

    expect(fn () => DB::table('pacientes')->where('id', $paciente->id)->update(['zona' => 'centro']))
        ->toThrow(QueryException::class, 'pacientes_zona_check');
});

it('arma el nombre completo sin espacios de más', function () {
    $paciente = Paciente::factory()->make([
        'primer_nombre' => 'María', 'segundo_nombre' => null, 'primer_apellido' => 'Pérez', 'segundo_apellido' => 'Gómez',
    ]);

    expect($paciente->nombre_completo)->toBe('María Pérez Gómez');
});

it('busca por documento o por palabras del nombre, sin tildes y en cualquier orden', function () {
    $juan = Paciente::factory()->create(['primer_nombre' => 'Juan', 'segundo_nombre' => 'José', 'primer_apellido' => 'Pérez', 'numero_documento' => '1032456789']);
    $ana = Paciente::factory()->create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Ruiz', 'numero_documento' => '52111222']);

    expect(Paciente::buscar('perez juan')->pluck('id')->all())->toBe([$juan->id])
        ->and(Paciente::buscar('JOSE')->pluck('id')->all())->toBe([$juan->id])
        ->and(Paciente::buscar('52.111')->pluck('id')->all())->toBe([$ana->id])
        ->and(Paciente::buscar('100%')->count())->toBe(0);
});

it('audita la creación y los cambios, pero no el valor de la discapacidad', function () {
    $paciente = Paciente::factory()->create();
    $paciente->update(['tiene_discapacidad' => true, 'direccion' => 'Calle 1 # 2-3']);

    $cambio = $paciente->audits()->where('event', 'updated')->sole();

    expect($paciente->audits()->where('event', 'created')->exists())->toBeTrue()
        ->and($cambio->new_values['direccion'])->toBe('Calle 1 # 2-3')
        ->and($cambio->old_values['tiene_discapacidad'])->toBe(DatoReservado::TEXTO)
        ->and($cambio->new_values['tiene_discapacidad'])->toBe(DatoReservado::TEXTO);
});
