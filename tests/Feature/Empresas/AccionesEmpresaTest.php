<?php

use App\Actions\Empresas\ActualizarEmpresa;
use App\Actions\Empresas\CambiarEstadoEmpresa;
use App\Actions\Empresas\CrearEmpresa;
use App\Models\Empresa;
use Illuminate\Validation\ValidationException;

function datosEmpresa(array $cambios = []): array
{
    return array_merge([
        'razon_social' => 'Constructora Ejemplo S.A.S.',
        'nit' => '900123456',
        'representante_legal' => 'Nombre Apellido',
        'telefono' => '601 555 0101',
        'direccion' => 'Calle 1 # 2-3, Bogotá',
    ], $cambios);
}

function erroresAlCrear(array $datos): array
{
    try {
        app(CrearEmpresa::class)($datos);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

describe('CrearEmpresa', function () {
    it('crea la empresa activa y limpia espacios y puntos del NIT', function () {
        $empresa = app(CrearEmpresa::class)(datosEmpresa([
            'razon_social' => '  Constructora   Ejemplo S.A.S. ',
            'nit' => '900.123.456',
        ]));

        expect($empresa->refresh())
            ->razon_social->toBe('Constructora Ejemplo S.A.S.')
            ->nit->toBe('900123456')
            ->activo->toBeTrue();
    });

    it('exige los cinco campos', function () {
        expect(array_keys(erroresAlCrear([])))
            ->toBe(['razon_social', 'nit', 'representante_legal', 'telefono', 'direccion']);
    });

    it('rechaza el NIT con dígito de verificación y explica cómo escribirlo', function () {
        expect(erroresAlCrear(datosEmpresa(['nit' => '900123456-7']))['nit'])
            ->toContain('Escriba solo los dígitos del NIT, sin dígito de verificación.');
    });

    it('respeta los límites de dígitos del NIT de la configuración', function () {
        config(['empresas.nit_min_digitos' => 9]);

        expect(erroresAlCrear(datosEmpresa(['nit' => '12345678'])))->toHaveKey('nit')
            ->and(erroresAlCrear(datosEmpresa(['nit' => '123456789'])))->toBe([]);
    });

    it('rechaza un NIT repetido, también si la otra empresa está inactiva', function () {
        Empresa::factory()->inactiva()->create(['nit' => '900123456']);

        expect(erroresAlCrear(datosEmpresa())['nit'])->toBe(['Ya existe una empresa con este NIT.']);
    });

    it('rechaza teléfonos que no lo son', function () {
        expect(erroresAlCrear(datosEmpresa(['telefono' => 'no tiene'])))->toHaveKey('telefono')
            ->and(erroresAlCrear(datosEmpresa(['telefono' => '+57 (601) 555-0101'])))->toBe([]);
    });
});

describe('ActualizarEmpresa', function () {
    it('edita sin chocar con su propio NIT y no toca el estado', function () {
        $empresa = Empresa::factory()->create(['nit' => '900123456']);

        app(ActualizarEmpresa::class)($empresa, datosEmpresa(['telefono' => '300 000 0000', 'activo' => false]));

        expect($empresa->refresh())
            ->telefono->toBe('300 000 0000')
            ->activo->toBeTrue();
    });

    it('no deja poner el NIT de otra empresa', function () {
        Empresa::factory()->create(['nit' => '800987654']);
        $empresa = Empresa::factory()->create(['nit' => '900123456']);

        expect(fn () => app(ActualizarEmpresa::class)($empresa, datosEmpresa(['nit' => '800987654'])))
            ->toThrow(ValidationException::class);
    });
});

describe('CambiarEstadoEmpresa', function () {
    it('desactiva y reactiva sin borrar, y deja cada cambio en la auditoría', function () {
        $empresa = Empresa::factory()->create();

        app(CambiarEstadoEmpresa::class)($empresa, false);
        app(CambiarEstadoEmpresa::class)($empresa, true);

        $cambios = $empresa->audits()->where('event', 'updated')->oldest('id')->get()
            ->map(fn ($audit) => $audit->new_values)->all();

        expect(Empresa::whereKey($empresa->id)->exists())->toBeTrue()
            ->and($cambios)->toBe([['activo' => false], ['activo' => true]]);
    });

    it('no audita nada si el estado no cambia', function () {
        $empresa = Empresa::factory()->create();

        app(CambiarEstadoEmpresa::class)($empresa, true);

        expect($empresa->audits()->where('event', 'updated')->count())->toBe(0);
    });
});
