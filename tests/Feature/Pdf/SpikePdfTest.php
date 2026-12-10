<?php

use App\Console\Commands\SpikePdf;
use Illuminate\Support\Facades\Storage;

it('genera el PDF de prueba del audiograma en el disco privado', function () {
    Storage::fake('local');

    $this->artisan('fonocore:spike-pdf')->assertSuccessful();

    Storage::disk('local')->assertExists(SpikePdf::RUTA);

    $pdf = Storage::disk('local')->get(SpikePdf::RUTA);

    expect($pdf)->toStartWith('%PDF-')
        ->and(substr_count($pdf, '/Type /Page'))->toBeGreaterThanOrEqual(1);
});

it('configura dompdf sin acceso remoto, sin PHP ni JavaScript y encerrado en public/', function () {
    $opciones = config('dompdf.options');

    expect($opciones['enable_remote'])->toBeFalse()
        ->and($opciones['enable_php'])->toBeFalse()
        ->and($opciones['enable_javascript'])->toBeFalse()
        ->and($opciones['chroot'])->toBe(realpath(public_path()))
        ->and(array_keys($opciones['allowed_protocols']))->toBe(['data://', 'file://']);
});
