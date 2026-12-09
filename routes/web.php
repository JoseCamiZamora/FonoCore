<?php

use App\Enums\Area;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
| Grupos por área (plan §3.3). Cada grupo exige sesión y uno de los permisos del área
| (App\Enums\Area::permisos()); nunca se pregunta por el nombre del rol.
| Las rutas de contenido clínico deben llamarse "hc.*" y exigir el permiso hc.ver
| (lo verifica tests/Feature/Rutas/ProteccionDeRutasTest.php).
*/

// Interno: registrador y profesional.
Route::middleware(['auth', Area::Interna->middleware()])->group(function () {
    Route::view('/', 'inicio')->name('inicio');
});

// Administración: super admin.
Route::middleware(['auth', Area::Administracion->middleware()])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::view('/', 'admin.inicio')->name('inicio');
    });

// Portal de empresa.
Route::middleware(['auth', Area::Portal->middleware()])
    ->prefix('portal')
    ->name('portal.')
    ->group(function () {
        Route::view('/', 'portal.inicio')->name('inicio');
    });

// Ajustes de la cuenta: cualquier usuario autenticado.
Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
