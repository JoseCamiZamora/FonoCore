<?php

use App\Models\User;

it('las iniciales del avatar son la primera y la última palabra del nombre', function (string $nombre, string $iniciales) {
    expect((new User(['name' => $nombre]))->initials())->toBe($iniciales);
})->with([
    ['Super admin de prueba', 'SP'],
    ['Doctora Demo', 'DD'],
    ['laura gómez', 'LG'],
    ['  María   José Pérez Ñáñez ', 'MÑ'],
    ['Andrea', 'A'],
    ['', ''],
]);
