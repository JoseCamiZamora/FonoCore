<?php

use App\Models\Orden;
use App\Models\Paciente;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DatosEjemploSeeder;
use Illuminate\Support\Facades\Storage;

/*
| Datos de ejemplo de F1 (HC-F1-08). Corre DatabaseSeeder completo, con los catálogos oficiales: es la
| puesta en marcha real de un equipo nuevo.
*/

beforeEach(fn () => Storage::fake((string) config('registro.disco_archivos')));

it('siembra los pacientes y órdenes de ejemplo, y repetirlo no duplica nada', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $porDocumento = Paciente::with('ordenes')->get()->keyBy('numero_documento');
    $orden = fn (string $documento): Orden => $porDocumento[$documento]->ordenes->sole();

    expect($porDocumento)->toHaveCount(4)
        ->and(User::where('email', DatosEjemploSeeder::CORREO_REGISTRADOR)->count())->toBe(1)
        ->and($orden('1000000001')->examenes)->toHaveCount(2)
        ->and($orden('1000000001')->tieneConsentimiento())->toBeTrue()
        ->and($orden('1000000002')->tieneConsentimiento())->toBeFalse()
        ->and($orden('1000000003')->requiere_acompanante)->toBeTrue()
        ->and($porDocumento['1000000005']->registro_completo)->toBeFalse()
        ->and($porDocumento['1000000005']->ordenes)->toBeEmpty();
});

it('no se ejecuta fuera de local y pruebas', function (string $entorno) {
    app()->detectEnvironment(fn () => $entorno);

    app(DatosEjemploSeeder::class)->run();
})->with(['production', 'staging'])->throws(RuntimeException::class, 'solo se ejecuta en local y pruebas');
