<?php

namespace App\Livewire\Forms;

use App\Actions\Agenda\ActualizarDisponibilidad;
use App\Actions\Agenda\PublicarDisponibilidad;
use App\Models\Disponibilidad;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use App\Support\Agenda\CrucesDisponibilidad;
use App\Support\Agenda\DatosDisponibilidad;
use App\Support\Agenda\FestivosColombia;
use App\Support\Agenda\Publicacion;
use Carbon\CarbonImmutable;
use Closure;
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

    /** @var array<array-key, int|string> Días de la semana en que se repite, de 1 (lunes) a 7 (domingo). */
    public array $dias = [];

    /** Al repetir, publicar también los días que son festivos. */
    public bool $incluir_festivos = false;

    /** Formulario nuevo con la fecha propuesta y, si se repite, todos los días de atención marcados. */
    public function iniciar(CarbonImmutable $fecha): void
    {
        $this->reset();
        $this->fecha = $fecha->format('Y-m-d');
        $this->dias = array_values((array) config('clinico.dias_atencion'));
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
     * @throws ValidationException
     */
    public function publicar(Profesional $profesional): Publicacion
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

    /**
     * Festivos que caen en los días marcados al repetir, para ofrecer incluirlos.
     *
     * @return list<string> "viernes 25 de diciembre (Navidad)"
     */
    public function festivos(): array
    {
        $desde = $this->comoFecha($this->fecha);
        $hasta = $this->comoFecha($this->repetir_hasta);

        if (! $this->repite || $desde === null || $hasta === null || $hasta > $desde->addWeeks((int) config('clinico.repeticion_max_semanas'))) {
            return [];
        }

        $festivos = [];

        foreach (DatosDisponibilidad::diasEntre($desde, $hasta, $this->dias) as $dia) {
            if (($nombre = FestivosColombia::nombre($dia)) !== null) {
                $festivos[] = self::enPalabras($dia)." ({$nombre})";
            }
        }

        return $festivos;
    }

    /**
     * Cuántas citas caben con las horas escritas y qué días se van a publicar; vacío si aún no se puede calcular.
     */
    public function resumen(?Profesional $profesional): string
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

        return (count($bloques) === 1 ? 'Cabe 1 cita: ' : 'Caben '.count($bloques).' citas: ').$horas.'.'
            .($this->repite && $profesional !== null ? $this->resumenRepeticion($profesional) : $this->avisoFestivo());
    }

    /** Qué días se van a publicar al repetir y cuáles se saltan; vacío si los datos aún no sirven. */
    private function resumenRepeticion(Profesional $profesional): string
    {
        try {
            $espacios = DatosDisponibilidad::espacios($this->all());
        } catch (ValidationException) {
            return ''; // El error se muestra en su campo al publicar.
        }

        ['libres' => $libres, 'cruzados' => $cruzados] = CrucesDisponibilidad::separar($profesional, $espacios);

        if ($libres === []) {
            return ' Todos esos días ya tienen horas que se cruzan con estas.';
        }

        $primero = self::enPalabras($libres[0]['inicio']);

        return (count($libres) === 1
            ? " Se publica 1 día: {$primero}."
            : ' Se publican '.count($libres)." días, del {$primero} al ".self::enPalabras($libres[count($libres) - 1]['inicio']).'.')
            .($cruzados === [] ? '' : ' Se saltan los que ya tienen horas que se cruzan: '.CrucesDisponibilidad::enumerar($cruzados).'.');
    }

    /** Un solo espacio en festivo se puede publicar, pero se avisa. */
    private function avisoFestivo(): string
    {
        $fecha = $this->comoFecha($this->fecha);
        $nombre = $fecha === null ? null : FestivosColombia::nombre($fecha);

        return $fecha === null || $nombre === null ? '' : ' Ojo: el '.self::enPalabras($fecha)." es festivo ({$nombre}).";
    }

    private function comoFecha(string $texto): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $texto);
        } catch (Throwable) {
            return null;
        }
    }

    private static function enPalabras(CarbonImmutable $dia): string
    {
        return $dia->translatedFormat('l j \d\e F');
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
