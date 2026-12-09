<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Requisitos de entorno de CLAUDE.md §1 y §4. Si una de estas pruebas falla,
 * la configuración se desvió de lo acordado: corregir la configuración, no la prueba.
 */

it('usa PostgreSQL 16 o superior', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');

    $versionNumerica = (int) DB::selectOne('show server_version_num')->server_version_num;

    expect($versionNumerica)->toBeGreaterThanOrEqual(160000);
});

it('trabaja con la zona horaria de Bogotá', function () {
    expect(config('app.timezone'))->toBe('America/Bogota')
        ->and(now()->getTimezone()->getName())->toBe('America/Bogota');
});

it('fija la sesión de PostgreSQL en la zona de la aplicación, sin depender del servidor', function () {
    expect(DB::selectOne('show time zone')->TimeZone)->toBe(config('app.timezone'));
});

it('lee de la base el mismo instante que escribió', function () {
    $ahora = now()->startOfSecond();

    $leido = DB::selectOne('select ?::timestamptz as instante', [$ahora->format('Y-m-d H:i:s')])->instante;

    expect(CarbonImmutable::parse($leido)->equalTo($ahora))->toBeTrue();
});

it('usa español como idioma de la aplicación', function () {
    expect(config('app.locale'))->toBe('es')
        ->and(app()->getLocale())->toBe('es');
});

it('guarda las fechas con zona horaria en la base de datos', function () {
    $tipo = DB::selectOne(
        "select data_type from information_schema.columns where table_name = 'users' and column_name = 'created_at'"
    )->data_type;

    expect($tipo)->toBe('timestamp with time zone');
});
