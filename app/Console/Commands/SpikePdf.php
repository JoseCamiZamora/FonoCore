<?php

namespace App\Console\Commands;

use App\View\Components\Audiograma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

/**
 * Spike de F0 (plan §7, riesgo "PDF con dompdf"): genera un PDF con el audiograma SVG
 * en sus dos variantes (inline y data-URI) para revisar a ojo cómo lo dibuja dompdf,
 * en local o en staging. Usa umbrales sintéticos y guarda en el disco privado.
 */
class SpikePdf extends Command
{
    public const RUTA = 'spikes/audiograma.pdf';

    protected $signature = 'fonocore:spike-pdf';

    protected $description = 'Genera el PDF de prueba del audiograma SVG (spike de F0, datos sintéticos)';

    /**
     * Umbrales sintéticos: caída en agudos con muesca en 4 kHz y un dato faltante en el oído izquierdo.
     *
     * @var array{derecho: array<int, int|null>, izquierdo: array<int, int|null>}
     */
    public const UMBRALES_SINTETICOS = [
        'derecho' => [250 => 10, 500 => 10, 1000 => 15, 2000 => 20, 3000 => 30, 4000 => 45, 6000 => 35, 8000 => 25],
        'izquierdo' => [250 => 15, 500 => 15, 1000 => 10, 2000 => 25, 3000 => null, 4000 => 50, 6000 => 40, 8000 => 30],
    ];

    public function handle(): int
    {
        $svg = Blade::renderComponent(new Audiograma(self::UMBRALES_SINTETICOS));

        $pdf = Pdf::loadView('pdf.spike-audiograma', [
            'umbrales' => self::UMBRALES_SINTETICOS,
            'svgBase64' => base64_encode($svg),
            'generadoEn' => now()->format('Y-m-d H:i:s T'),
        ])->setPaper('letter')->output();

        Storage::disk('local')->put(self::RUTA, $pdf);

        $this->info('PDF generado en el disco privado: '.Storage::disk('local')->path(self::RUTA));
        $this->line('Tamaño: '.number_format(strlen($pdf)).' bytes · SHA-256: '.hash('sha256', $pdf));

        return self::SUCCESS;
    }
}
