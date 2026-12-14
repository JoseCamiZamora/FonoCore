<?php

namespace App\Livewire\Forms;

use App\Actions\Agenda\ActualizarDisponibilidad;
use App\Actions\Agenda\PublicarDisponibilidad;
use App\Models\Disponibilidad;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Form;
use Throwable;

/**
 * Campos de un espacio de disponibilidad (HC-F2-01). Las reglas viven en DatosDisponibilidad y las aplican las
 * Acciones; aquí solo se guardan los valores y se pasan los errores a cada campo.
 */
class DisponibilidadForm extends Form
{
    public string $fecha = '';

    public string $desde = '08:00';

    public string $hasta = '12:00';

    public int|string|null $duracion = null;

    public bool $repite = false;

    public string $repetir_hasta = '';

    public function iniciar(): void
    {
        $this->reset();
        $this->duracion = (int) config('clinico.cita_minutos');
    }

    public function cargar(Disponibilidad $disponibilidad): void
    {
        $this->reset();
        $this->fecha = $disponibilidad->inicio->format('Y-m-d');
        $this->desde = $disponibilidad->inicio->format('H:i');
        $this->hasta = $disponibilidad->fin->format('H:i');
        $this->duracion = $disponibilidad->duracion_minutos;
    }

    /**
     * @return Collection<int, Disponibilidad>
     *
     * @throws ValidationException
     */
    public function publicar(Profesional $profesional): Collection
    {
        return $this->conErroresDeCampo(fn () => app(PublicarDisponibilidad::class)($profesional, $this->all()));
    }

    /**
     * @throws ValidationException
     */
    public function actualizar(Disponibilidad $disponibilidad): Disponibilidad
    {
        return $this->conErroresDeCampo(fn () => app(ActualizarDisponibilidad::class)($disponibilidad, $this->all()));
    }

    /** Cuántas citas caben con las horas escritas; vacío si aún no se puede calcular. */
    public function resumen(): string
    {
        if ($this->desde === '' || $this->hasta === '' || (int) $this->duracion < (int) config('clinico.cita_minutos_minimo')) {
            return '';
        }

        try {
            $bloques = Bloque::dividir(
                CarbonImmutable::parse("2000-01-01 {$this->desde}"),
                CarbonImmutable::parse("2000-01-01 {$this->hasta}"),
                (int) $this->duracion,
            );
        } catch (Throwable) {
            return '';
        }

        if ($bloques === []) {
            return 'En ese horario no cabe ninguna cita. Revise las horas.';
        }

        $horas = implode(', ', array_map(fn (Bloque $b) => $b->inicio->format('H:i'), $bloques));

        return (count($bloques) === 1 ? 'Cabe 1 cita: ' : 'Caben '.count($bloques).' citas: ').$horas.'.';
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $accion
     * @return T
     *
     * @throws ValidationException
     */
    private function conErroresDeCampo(Closure $accion): mixed
    {
        try {
            return $accion();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())
                    ->mapWithKeys(fn (array $mensajes, string $campo) => [$this->getPropertyName().'.'.$campo => $mensajes])
                    ->all()
            );
        }
    }
}
