<?php

use Illuminate\Support\Facades\Route;

it('no expone el registro público de usuarios', function () {
    expect(Route::has('register'))->toBeFalse();

    $this->get('/register')->assertNotFound();
});

it('no muestra el enlace de registro en el login', function () {
    $this->get('/login')->assertOk()->assertDontSee('/register');
});
