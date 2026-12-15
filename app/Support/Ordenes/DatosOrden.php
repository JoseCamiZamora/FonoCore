<?php

namespace App\Support\Ordenes;

use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\TipoExamen;
use App\Models\Orden;
use App\Models\Paciente;
use App\Support\Pacientes\Edad;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Throwable;

/**
 * Limpieza y reglas de la orden (HC-F1-05, plan §4 y §4.2), en un solo lugar. Las usan el formulario
 * (Livewire) y la Acción CrearOrden.
 *
 * Reglas que dependen del paciente:
 * - Independiente: la orden no lleva empresas.
 * - Empleado: la convenio es obligatoria; la usuaria es la misma salvo que se marque que es otra.
 * - Menor de edad a la fecha de la orden (config ordenes.mayoria_de_edad): el acompañante es obligatorio.
 */
final class DatosOrden
{
    public const CAMPOS = [
        'fecha', 'tipo_evaluacion_id', 'examenes',
        'empresa_convenio_id', 'otra_empresa_usuaria', 'empresa_usuaria_id',
        'cargo', 'descripcion_cargo', 'area', 'turno_id', 'rango_salarial_id', 'fuente_exposicion_id',
        'requiere_acompanante', 'acompanante_nombre', 'acompanante_documento', 'acompanante_parentesco', 'acompanante_telefono',
        'responsable_es_otro', 'responsable_nombre', 'responsable_documento', 'responsable_parentesco', 'responsable_telefono',
    ];

    /** Columnas de la tabla ordenes que se llenan desde estos datos. */
    public const COLUMNAS = [
        'fecha', 'tipo_evaluacion_id', 'empresa_convenio_id', 'empresa_usuaria_id',
        'cargo', 'descripcion_cargo', 'area', 'turno_id', 'rango_salarial_id', 'fuente_exposicion_id',
        'requiere_acompanante', 'acompanante_nombre', 'acompanante_documento', 'acompanante_parentesco', 'acompanante_telefono',
        'responsable_es_otro', 'responsable_nombre', 'responsable_documento', 'responsable_parentesco', 'responsable_telefono',
    ];

    private const IDENTIFICADORES = [
        'tipo_evaluacion_id', 'empresa_convenio_id', 'empresa_usuaria_id', 'turno_id', 'rango_salarial_id', 'fuente_exposicion_id',
    ];

    private const BOOLEANOS = ['otra_empresa_usuaria', 'requiere_acompanante', 'responsable_es_otro'];

    private const ACOMPANANTE = ['acompanante_nombre', 'acompanante_documento', 'acompanante_parentesco', 'acompanante_telefono'];

    private const RESPONSABLE = ['responsable_nombre', 'responsable_documento', 'responsable_parentesco', 'responsable_telefono'];

    /**
     * Quita espacios sobrantes, deja en null lo vacío, convierte identificadores a entero y aplica las reglas
     * del paciente: sin empresas si es independiente, usuaria = convenio si no es otra, y acompañante
     * obligatorio si es menor de edad. Lo que no aplica se borra (no se guarda un acompañante no pedido).
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function normalizar(array $datos, Paciente $paciente): array
    {
        $limpios = [];

        foreach (self::CAMPOS as $campo) {
            $valor = $datos[$campo] ?? null;

            if (in_array($campo, self::BOOLEANOS, true)) {
                $limpios[$campo] = filter_var($valor, FILTER_VALIDATE_BOOLEAN);

                continue;
            }

            if ($campo === 'examenes') {
                $limpios[$campo] = collect(is_array($valor) ? $valor : [])
                    ->map(fn (mixed $id) => is_scalar($id) && ctype_digit((string) $id) ? (int) $id : $id)
                    ->unique()
                    ->values()
                    ->all();

                continue;
            }

            $valor = is_scalar($valor) ? trim((string) preg_replace('/[ \t]+/u', ' ', (string) $valor)) : null;
            $valor = $valor === '' ? null : $valor;

            if ($valor !== null && in_array($campo, self::IDENTIFICADORES, true)) {
                $valor = ctype_digit($valor) ? (int) $valor : $valor;
            }

            $limpios[$campo] = $valor;
        }

        foreach (['acompanante_documento', 'responsable_documento'] as $campo) {
            if ($limpios[$campo] !== null) {
                $limpios[$campo] = mb_strtoupper(str_replace(['.', ' ', ','], '', (string) $limpios[$campo]));
            }
        }

        if ($paciente->es_independiente) {
            $limpios['empresa_convenio_id'] = null;
            $limpios['empresa_usuaria_id'] = null;
            $limpios['otra_empresa_usuaria'] = false;
        } elseif (! $limpios['otra_empresa_usuaria']) {
            $limpios['empresa_usuaria_id'] = $limpios['empresa_convenio_id'];
        }

        if (self::esMenorDeEdad($paciente, $limpios['fecha'])) {
            $limpios['requiere_acompanante'] = true;
        }

        if (! $limpios['requiere_acompanante']) {
            $limpios['responsable_es_otro'] = false;

            foreach (self::ACOMPANANTE as $campo) {
                $limpios[$campo] = null;
            }
        }

        if (! $limpios['responsable_es_otro']) {
            foreach (self::RESPONSABLE as $campo) {
                $limpios[$campo] = null;
            }
        }

        return $limpios;
    }

    /**
     * @param  array<string, mixed>  $datos  Datos ya normalizados.
     * @return array<string, list<mixed>>
     */
    public static function reglas(array $datos, Paciente $paciente): array
    {
        $documento = ['string', 'max:20', 'regex:/^[A-Z0-9-]{3,20}$/'];
        $telefono = ['string', 'regex:/^[0-9+()\- ]{7,30}$/'];
        $persona = fn (bool $obligatorio) => [
            'nombre' => [$obligatorio ? 'required' : 'nullable', 'string', 'max:150', 'regex:/^[\pL\s\'.-]+$/u'],
            'documento' => [$obligatorio ? 'required' : 'nullable', ...$documento],
            'parentesco' => [$obligatorio ? 'required' : 'nullable', 'string', 'max:60'],
            'telefono' => [$obligatorio ? 'required' : 'nullable', ...$telefono],
        ];

        $acompanante = $persona((bool) $datos['requiere_acompanante']);
        $responsable = $persona((bool) $datos['responsable_es_otro']);
        $empresa = Rule::exists('empresas', 'id')->where('activo', true);

        $fecha = ['required', 'date_format:Y-m-d', 'before_or_equal:today'];

        if ($paciente->fecha_nacimiento !== null) {
            $fecha[] = 'after_or_equal:'.$paciente->fecha_nacimiento->format('Y-m-d');
        }

        $reglas = [
            'fecha' => $fecha,
            'tipo_evaluacion_id' => ['required', 'integer', self::activo('tipos_evaluacion')],
            'examenes' => ['required', 'array', 'min:1'],
            'examenes.*' => ['integer', 'distinct', self::activo('tipos_examen')->whereIn('codigo', array_keys((array) config('ordenes.enfasis_por_examen')))],
            'cargo' => ['required', 'string', 'max:150'],
            'descripcion_cargo' => ['nullable', 'string', 'max:1000'],
            'area' => ['nullable', 'string', 'max:100'],
            'turno_id' => ['required', 'integer', self::activo('turnos')],
            'rango_salarial_id' => ['required', 'integer', self::activo('rangos_salariales')],
            'fuente_exposicion_id' => ['required', 'integer', self::activo('fuentes_exposicion')],
            'otra_empresa_usuaria' => ['boolean'],
            'requiere_acompanante' => ['boolean'],
            'responsable_es_otro' => ['boolean'],
        ];

        if ($paciente->es_independiente) {
            $reglas['empresa_convenio_id'] = ['prohibited'];
            $reglas['empresa_usuaria_id'] = ['prohibited'];
        } else {
            $reglas['empresa_convenio_id'] = ['required', 'integer', $empresa];
            $reglas['empresa_usuaria_id'] = $datos['otra_empresa_usuaria']
                ? ['required', 'integer', 'different:empresa_convenio_id', clone $empresa]
                : ['nullable', 'integer', 'same:empresa_convenio_id'];
        }

        foreach ($acompanante as $campo => $reglasCampo) {
            $reglas["acompanante_{$campo}"] = $reglasCampo;
        }

        foreach ($responsable as $campo => $reglasCampo) {
            $reglas["responsable_{$campo}"] = $reglasCampo;
        }

        return $reglas;
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'fecha.before_or_equal' => 'La fecha de la orden no puede ser futura.',
            'fecha.after_or_equal' => 'La fecha de la orden no puede ser anterior al nacimiento del paciente.',
            'examenes.required' => 'Elija al menos un examen.',
            'examenes.min' => 'Elija al menos un examen.',
            'examenes.*.exists' => 'Ese examen no se puede pedir.',
            'empresa_convenio_id.required' => 'Elija la empresa convenio (la que pide y paga el examen).',
            'empresa_usuaria_id.required' => 'Elija la empresa donde trabaja o desmarque «La empresa donde trabaja es otra».',
            'empresa_usuaria_id.different' => 'La empresa usuaria es la misma convenio: desmarque «La empresa donde trabaja es otra».',
            'acompanante_nombre.regex' => 'Escriba solo letras.',
            'responsable_nombre.regex' => 'Escriba solo letras.',
            'acompanante_documento.regex' => 'Escriba solo el número del documento, sin puntos.',
            'responsable_documento.regex' => 'Escriba solo el número del documento, sin puntos.',
            'acompanante_telefono.regex' => 'Escriba un teléfono de al menos 7 dígitos (se permiten espacios, guiones, paréntesis y +).',
            'responsable_telefono.regex' => 'Escriba un teléfono de al menos 7 dígitos (se permiten espacios, guiones, paréntesis y +).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function atributos(): array
    {
        return [
            'fecha' => 'fecha de la orden',
            'tipo_evaluacion_id' => 'tipo de evaluación',
            'examenes' => 'exámenes',
            'examenes.*' => 'examen',
            'empresa_convenio_id' => 'empresa convenio',
            'empresa_usuaria_id' => 'empresa usuaria',
            'cargo' => 'cargo',
            'descripcion_cargo' => 'descripción del cargo',
            'area' => 'área',
            'turno_id' => 'turno',
            'rango_salarial_id' => 'rango salarial',
            'fuente_exposicion_id' => 'fuente de la exposición',
            'acompanante_nombre' => 'nombre del acompañante',
            'acompanante_documento' => 'documento del acompañante',
            'acompanante_parentesco' => 'parentesco del acompañante',
            'acompanante_telefono' => 'teléfono del acompañante',
            'responsable_nombre' => 'nombre del responsable',
            'responsable_documento' => 'documento del responsable',
            'responsable_parentesco' => 'parentesco del responsable',
            'responsable_telefono' => 'teléfono del responsable',
        ];
    }

    /**
     * Edad cumplida del paciente en la fecha de la orden; null si la fecha no es válida o no hay nacimiento.
     */
    public static function edadEn(Paciente $paciente, mixed $fecha): ?int
    {
        if ($paciente->fecha_nacimiento === null || ! is_string($fecha)) {
            return null;
        }

        try {
            $dia = CarbonImmutable::createFromFormat('!Y-m-d', $fecha);
        } catch (Throwable) {
            return null;
        }

        if ($dia === null || $dia->format('Y-m-d') !== $fecha || $dia->lessThan($paciente->fecha_nacimiento)) {
            return null;
        }

        return Edad::enAnios($paciente->fecha_nacimiento, $dia);
    }

    public static function esMenorDeEdad(Paciente $paciente, mixed $fecha): bool
    {
        $edad = self::edadEn($paciente, $fecha);

        return $edad !== null && $edad < (int) config('ordenes.mayoria_de_edad');
    }

    /**
     * Énfasis de cada examen pedido: [tipo_examen_id => enfasis_id], según config ordenes.enfasis_por_examen.
     *
     * @param  list<int>  $tiposExamen
     * @return array<int, int|null>
     */
    public static function enfasisPorExamen(array $tiposExamen): array
    {
        $mapa = (array) config('ordenes.enfasis_por_examen');
        $codigos = TipoExamen::whereIn('id', $tiposExamen)->pluck('codigo', 'id');
        $enfasis = Enfasis::whereIn('codigo', array_values($mapa))->pluck('id', 'codigo');

        $resultado = [];
        foreach ($tiposExamen as $id) {
            $codigoEnfasis = $mapa[$codigos[$id] ?? ''] ?? null;
            $resultado[$id] = $codigoEnfasis !== null ? ($enfasis[$codigoEnfasis] ?? null) : null;
        }

        return $resultado;
    }

    /** Datos laborales que se corrigen desde la historia clínica (HC-F3-04). */
    public const LABORALES = ['cargo', 'descripcion_cargo', 'area', 'turno_id', 'rango_salarial_id', 'fuente_exposicion_id'];

    /**
     * Reglas de los datos laborales al corregirlos en una orden que ya existe: las mismas de la orden, pero la opción
     * que ya tenía vale aunque la hayan desactivado después.
     *
     * @return array<string, list<mixed>>
     */
    public static function reglasLaborales(Orden $orden): array
    {
        $catalogo = fn (string $tabla, string $campo) => Rule::exists($tabla, 'id')
            ->where(fn ($q) => $q->where('activo', true)->orWhere('id', $orden->getAttribute($campo)));

        return [
            'cargo' => ['required', 'string', 'max:150'],
            'descripcion_cargo' => ['nullable', 'string', 'max:1000'],
            'area' => ['nullable', 'string', 'max:100'],
            'turno_id' => ['required', 'integer', $catalogo('turnos', 'turno_id')],
            'rango_salarial_id' => ['required', 'integer', $catalogo('rangos_salariales', 'rango_salarial_id')],
            'fuente_exposicion_id' => ['required', 'integer', $catalogo('fuentes_exposicion', 'fuente_exposicion_id')],
        ];
    }

    private static function activo(string $tabla): Exists
    {
        return Rule::exists($tabla, 'id')->where('activo', true);
    }
}
