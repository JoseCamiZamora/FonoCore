<?php

namespace App\Livewire\Agenda;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Semana que se está viendo en una pantalla de agenda (HC-F2-01). Va en la URL (?semana=2026-12-14).
 */
trait ConSemana
{
    #[Url]
    public string $semana = '';

    public function semanaAnterior(): void
    {
        $this->irA($this->lunes()->subWeek());
    }

    public function semanaSiguiente(): void
    {
        $this->irA($this->lunes()->addWeek());
    }

    public function irAHoy(): void
    {
        $this->irA(CarbonImmutable::today());
    }

    protected function irA(CarbonImmutable $fecha): void
    {
        $this->semana = self::lunesDe($fecha)->format('Y-m-d');
    }

    /** Lunes de la semana de la URL; si no es una fecha válida, el de la semana actual. */
    protected function lunes(): CarbonImmutable
    {
        try {
            $fecha = CarbonImmutable::createFromFormat('!Y-m-d', $this->semana);
        } catch (Throwable) {
            $fecha = null;
        }

        return self::lunesDe($fecha ?? CarbonImmutable::today());
    }

    /**
     * Lunes de la semana en que cae una fecha. Si a esa semana ya no le queda ningún día de atención (el domingo,
     * con atención de lunes a sábado), es el de la semana siguiente: así no se abre una semana que ya pasó.
     */
    protected static function lunesDe(CarbonImmutable $fecha): CarbonImmutable
    {
        $lunes = $fecha->startOfWeek(CarbonInterface::MONDAY);
        $atencion = array_map('intval', (array) config('clinico.dias_atencion'));

        return $atencion !== [] && $fecha->dayOfWeekIso > max($atencion) ? $lunes->addWeek() : $lunes;
    }

    /**
     * Días de atención de la semana (config clinico.dias_atencion).
     *
     * @return list<CarbonImmutable>
     */
    protected function dias(): array
    {
        return array_map(fn (int $dia) => $this->lunes()->addDays($dia - 1), array_values((array) config('clinico.dias_atencion')));
    }

    protected function tituloSemana(): string
    {
        $dias = $this->dias();
        $primero = $dias[0];
        $ultimo = $dias[count($dias) - 1];

        return $primero->isSameMonth($ultimo)
            ? $primero->format('j').' al '.$ultimo->translatedFormat('j \d\e F \d\e Y')
            : $primero->translatedFormat('j \d\e F').' al '.$ultimo->translatedFormat('j \d\e F \d\e Y');
    }
}
