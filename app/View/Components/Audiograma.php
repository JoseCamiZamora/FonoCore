<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Audiograma en SVG generado en el servidor (plan §3.5 y §3.8). Es el mismo componente
 * en la pantalla y en el PDF, así lo que ve la profesional es lo que se imprime.
 *
 * Versión del spike de F0: vía aérea de ambos oídos con los símbolos convencionales
 * (oído derecho: círculo rojo; oído izquierdo: X azul). Masking, no respuesta y vía ósea
 * se agregan en HC-F3-03. Aquí solo hay geometría de dibujo, ningún cálculo clínico.
 */
class Audiograma extends Component
{
    public const DB_MINIMO = -10;

    public const DB_MAXIMO = 120;

    public const PASO_DB = 10;

    /** Frecuencias por defecto, las de la plantilla de Tamiz (plan §3.4). */
    public const FRECUENCIAS = [250, 500, 1000, 2000, 3000, 4000, 6000, 8000];

    public int $ancho = 520;

    public int $alto = 400;

    private int $margenIzquierdo = 48;

    private int $margenSuperior = 36;

    private int $margenDerecho = 16;

    private int $margenInferior = 16;

    /**
     * @param  array{derecho?: array<int, int|null>, izquierdo?: array<int, int|null>}  $umbrales  dB HL por frecuencia (Hz); null = sin dato
     * @param  list<int>  $frecuencias
     */
    public function __construct(
        public array $umbrales = [],
        public array $frecuencias = self::FRECUENCIAS,
    ) {}

    public function render(): View
    {
        return view('components.audiograma');
    }

    /**
     * Posición horizontal de una frecuencia, en escala logarítmica (una octava = mismo ancho).
     */
    public function x(int $frecuencia): float
    {
        $minima = log(min($this->frecuencias), 2);
        $maxima = log(max($this->frecuencias), 2);
        $proporcion = $maxima === $minima ? 0.0 : (log($frecuencia, 2) - $minima) / ($maxima - $minima);

        return round($this->margenIzquierdo + $proporcion * $this->anchoUtil(), 2);
    }

    /**
     * Posición vertical de un nivel en dB HL: −10 arriba y 120 abajo, como en el audiograma clínico.
     */
    public function y(int $decibeles): float
    {
        $proporcion = ($decibeles - self::DB_MINIMO) / (self::DB_MAXIMO - self::DB_MINIMO);

        return round($this->margenSuperior + $proporcion * $this->altoUtil(), 2);
    }

    /**
     * Puntos con dato de un oído, en el orden de las frecuencias.
     *
     * @return list<array{frecuencia: int, db: int, x: float, y: float}>
     */
    public function puntos(string $oido): array
    {
        $valores = $this->umbrales[$oido] ?? [];
        $puntos = [];

        foreach ($this->frecuencias as $frecuencia) {
            $db = $valores[$frecuencia] ?? null;

            if ($db === null) {
                continue;
            }

            $puntos[] = ['frecuencia' => $frecuencia, 'db' => $db, 'x' => $this->x($frecuencia), 'y' => $this->y($db)];
        }

        return $puntos;
    }

    /**
     * Coordenadas "x,y x,y ..." para la polilínea que une los puntos de un oído.
     */
    public function trazo(string $oido): string
    {
        return collect($this->puntos($oido))
            ->map(fn (array $punto) => $punto['x'].','.$punto['y'])
            ->implode(' ');
    }

    /**
     * @return list<int>
     */
    public function nivelesDb(): array
    {
        return range(self::DB_MINIMO, self::DB_MAXIMO, self::PASO_DB);
    }

    public function etiquetaFrecuencia(int $frecuencia): string
    {
        return $frecuencia >= 1000 ? ($frecuencia / 1000).'k' : (string) $frecuencia;
    }

    public function izquierda(): int
    {
        return $this->margenIzquierdo;
    }

    public function derecha(): int
    {
        return $this->ancho - $this->margenDerecho;
    }

    public function arriba(): int
    {
        return $this->margenSuperior;
    }

    public function abajo(): int
    {
        return $this->alto - $this->margenInferior;
    }

    private function anchoUtil(): int
    {
        return $this->ancho - $this->margenIzquierdo - $this->margenDerecho;
    }

    private function altoUtil(): int
    {
        return $this->alto - $this->margenSuperior - $this->margenInferior;
    }
}
