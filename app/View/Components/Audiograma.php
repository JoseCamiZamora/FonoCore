<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Audiograma en SVG generado en el servidor (plan §3.5 y §3.8). Es el mismo componente
 * en la pantalla y en el PDF, así lo que ve la profesional es lo que se imprime.
 *
 * Vía aérea de ambos oídos con los símbolos convencionales: oído derecho, círculo rojo (triángulo si se enmascaró);
 * oído izquierdo, X azul (cuadrado si se enmascaró). Una "no respuesta" se dibuja abajo con una flecha y no se une
 * con la línea (HC-F3-03). Aquí solo hay geometría de dibujo, ningún cálculo clínico.
 */
class Audiograma extends Component
{
    public const DB_MINIMO = -10;

    public const DB_MAXIMO = 120;

    public const PASO_DB = 10;

    /** Espacio entre el borde del gráfico y la primera y la última frecuencia, para que sus símbolos no queden sobre el borde. */
    public const RELLENO_HORIZONTAL = 14;

    /** Frecuencias por defecto, las de la plantilla de Tamiz (plan §3.4). */
    public const FRECUENCIAS = [250, 500, 1000, 2000, 3000, 4000, 6000, 8000];

    public int $ancho = 520;

    public int $alto = 400;

    private int $margenIzquierdo = 48;

    private int $margenSuperior = 36;

    private int $margenDerecho = 16;

    private int $margenInferior = 16;

    /**
     * @param  array<string, array<int, int|array{db: int|null, enmascarado: bool, no_respuesta: bool}|null>>  $umbrales  oído => frecuencia (Hz) => dB HL, o el umbral completo (UmbralesHistoria); null = sin dato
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

        $relleno = self::RELLENO_HORIZONTAL;

        return round($this->margenIzquierdo + $relleno + $proporcion * ($this->anchoUtil() - 2 * $relleno), 2);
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
     * Puntos con dato de un oído, en el orden de las frecuencias. Una "no respuesta" va en el nivel más bajo.
     *
     * @return list<array{frecuencia: int, db: int, x: float, y: float, enmascarado: bool, no_respuesta: bool}>
     */
    public function puntos(string $oido): array
    {
        $valores = $this->umbrales[$oido] ?? [];
        $puntos = [];

        foreach ($this->frecuencias as $frecuencia) {
            $valor = $valores[$frecuencia] ?? null;
            $umbral = is_array($valor) ? $valor : ['db' => $valor, 'enmascarado' => false, 'no_respuesta' => false];

            if ($umbral['no_respuesta']) {
                $umbral['db'] = self::DB_MAXIMO;
            }

            if ($umbral['db'] === null) {
                continue;
            }

            $puntos[] = [
                'frecuencia' => $frecuencia,
                'db' => $umbral['db'],
                'x' => $this->x($frecuencia),
                'y' => $this->y($umbral['db']),
                'enmascarado' => $umbral['enmascarado'],
                'no_respuesta' => $umbral['no_respuesta'],
            ];
        }

        return $puntos;
    }

    /**
     * Coordenadas "x,y x,y ..." para la polilínea que une los puntos con respuesta de un oído.
     */
    public function trazo(string $oido): string
    {
        return collect($this->puntos($oido))
            ->reject(fn (array $punto) => $punto['no_respuesta'])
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
