<?php

use App\Support\Examenes\TextoGuardado;
use Carbon\CarbonImmutable;

beforeEach(fn () => $this->travelTo('2026-12-20 22:30:00'));

it('si se guardó hoy dice solo la hora', function () {
    expect(TextoGuardado::de(CarbonImmutable::parse('2026-12-20 14:39')))->toBe('Guardado a las 14:39');
});

it('si se guardó otro día dice también la fecha, para que un borrador viejo no parezca recién guardado', function () {
    expect(TextoGuardado::de(CarbonImmutable::parse('2026-12-18 14:39')))->toBe('Guardado el 18/12/2026 a las 14:39');
});

it('usa la hora de Bogotá aunque la fecha venga en UTC', function () {
    expect(TextoGuardado::de(CarbonImmutable::parse('2026-12-20 19:39', 'UTC')))->toBe('Guardado a las 14:39');
});
