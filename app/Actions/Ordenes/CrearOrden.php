<?php

namespace App\Actions\Ordenes;

use App\Actions\Consentimientos\HeredarConsentimiento;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Paciente;
use App\Support\Ordenes\DatosOrden;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Crea una orden con sus exámenes, en una sola transacción (HC-F1-05; CLAUDE.md §7).
 *
 * - Valida otra vez aunque el formulario ya lo haya hecho: la Acción no confía en quien la llama.
 * - No crea órdenes a un paciente con el registro incompleto (importado por Excel sin foto, HC-F1-07).
 * - El consecutivo sale de la secuencia ordenes_consecutivo_seq: dos órdenes a la vez nunca lo repiten.
 * - Los exámenes nacen Asignados y sin cita (la cita se pone en F2), cada uno con su énfasis.
 * - Si el paciente ya firmó, la orden hereda esa firma (HeredarConsentimiento).
 * - Si algo falla, no queda nada: ni la orden ni ningún examen.
 */
class CrearOrden
{
    public function __construct(private readonly HeredarConsentimiento $heredar) {}

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(Paciente $paciente, array $datos): Orden
    {
        if (! $paciente->registro_completo) {
            throw ValidationException::withMessages([
                'paciente' => 'El registro del paciente está incompleto. Complételo para poder crearle una orden.',
            ]);
        }

        $limpios = DatosOrden::normalizar($datos, $paciente);

        Validator::make(
            $limpios,
            DatosOrden::reglas($limpios, $paciente),
            DatosOrden::mensajes(),
            DatosOrden::atributos(),
        )->validate();

        $enfasis = DatosOrden::enfasisPorExamen($limpios['examenes']);

        if (in_array(null, $enfasis, true)) {
            throw ValidationException::withMessages([
                'examenes' => 'Uno de los exámenes no tiene énfasis configurado. Avise al administrador.',
            ]);
        }

        return DB::transaction(function () use ($paciente, $limpios, $enfasis) {
            $orden = new Orden(array_intersect_key($limpios, array_flip(DatosOrden::COLUMNAS)));
            $orden->paciente()->associate($paciente);
            $orden->consecutivo = (int) DB::scalar("SELECT nextval('ordenes_consecutivo_seq')");
            $orden->save();

            foreach ($enfasis as $tipoExamenId => $enfasisId) {
                $orden->examenes()->save(new Examen([
                    'tipo_examen_id' => $tipoExamenId,
                    'enfasis_id' => $enfasisId,
                ]));
            }

            ($this->heredar)($orden);

            return $orden->load('examenes');
        });
    }
}
