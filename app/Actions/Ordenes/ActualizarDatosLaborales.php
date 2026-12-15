<?php

namespace App\Actions\Ordenes;

use App\Enums\EstadoExamen;
use App\Models\Orden;
use App\Support\Ordenes\DatosOrden;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Corrige los datos laborales de la orden desde la historia clínica (HC-F3-04; plan §3.5): cargo, descripción, área,
 * turno, rango salarial y fuente de la exposición. La empresa, el convenio y el tipo de evaluación no se tocan aquí:
 * definen la orden y a quién le llega el certificado (decisión del 14 de diciembre de 2026). Queda auditado.
 *
 * Las historias ya cerradas no cambian: conservan en su encabezado los datos como estaban al cerrar.
 */
class ActualizarDatosLaborales
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(Orden $orden, array $datos): Orden
    {
        $limpios = [];
        foreach (DatosOrden::LABORALES as $campo) {
            $valor = $datos[$campo] ?? null;
            $valor = is_string($valor) ? trim((string) preg_replace('/\s+/u', ' ', $valor)) : $valor;
            $limpios[$campo] = $valor === '' ? null : $valor;
        }

        Validator::make($limpios, DatosOrden::reglasLaborales($orden), DatosOrden::mensajes(), DatosOrden::atributos())->validate();

        return DB::transaction(function () use ($orden, $limpios) {
            $vigente = Orden::whereKey($orden->id)->lockForUpdate()->firstOrFail();

            if (! $vigente->examenes()->where('estado', EstadoExamen::EnProceso->value)->exists()) {
                throw ValidationException::withMessages(['orden' => 'Los datos laborales se corrigen desde una historia abierta de esta orden.']);
            }

            foreach (['turno_id', 'rango_salarial_id', 'fuente_exposicion_id'] as $campo) {
                $limpios[$campo] = (int) $limpios[$campo];
            }

            $vigente->forceFill($limpios)->save();

            return $vigente;
        });
    }
}
