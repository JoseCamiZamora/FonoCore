<?php

namespace App\Support\Pacientes;

use App\Enums\Zona;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\TipoDocumento;
use App\Models\Paciente;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Limpieza y reglas de los campos del paciente (plan §4.2, decisión del 10 de diciembre de 2026),
 * en un solo lugar. Las usan el formulario (Livewire), las Acciones y la importación por Excel (HC-F1-07).
 *
 * Los selectores solo ofrecen opciones activas; al editar, la opción que el paciente ya tenía se acepta
 * aunque hoy esté inactiva (plan §4.3).
 */
final class DatosPaciente
{
    public const CAMPOS = [
        'tipo_documento_id', 'numero_documento',
        'primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido',
        'sexo_id', 'nacionalidad_id', 'fecha_nacimiento',
        'municipio_id', 'direccion', 'zona', 'telefono', 'telefono_secundario', 'correo',
        'eps_id', 'arl_id', 'afp_id',
        'identidad_genero_id', 'grupo_etnico_id', 'estado_civil_id', 'nivel_educativo_id', 'cuoc_id',
        'composicion_familiar', 'tiene_discapacidad', 'empresa_id', 'es_independiente',
    ];

    /** Columnas que deben estar llenas para que el registro quede completo (además de la foto). */
    public const OBLIGATORIOS = [
        'tipo_documento_id', 'numero_documento', 'primer_nombre', 'primer_apellido', 'sexo_id', 'nacionalidad_id',
        'fecha_nacimiento', 'municipio_id', 'direccion', 'zona', 'telefono', 'eps_id',
    ];

    /** Columna → tabla de catálogo, para validar que la opción exista. */
    private const CATALOGOS = [
        'tipo_documento_id' => 'tipos_documento',
        'sexo_id' => 'sexos',
        'nacionalidad_id' => 'paises',
        'municipio_id' => 'municipios',
        'eps_id' => 'eps',
        'arl_id' => 'arl',
        'afp_id' => 'afp',
        'identidad_genero_id' => 'identidades_genero',
        'grupo_etnico_id' => 'grupos_etnicos',
        'estado_civil_id' => 'estados_civiles',
        'nivel_educativo_id' => 'niveles_educativos',
        'cuoc_id' => 'cuoc',
        'empresa_id' => 'empresas',
    ];

    private const BOOLEANOS = ['tiene_discapacidad', 'es_independiente'];

    /**
     * Quita espacios sobrantes, deja en null lo vacío, convierte los identificadores a entero y,
     * del documento, quita puntos y espacios y pasa a mayúsculas ("1.032.456" → "1032456").
     * Si el documento es colombiano, la nacionalidad es Colombia; si es independiente, no hay empresa.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function normalizar(array $datos): array
    {
        $limpios = [];

        foreach (self::CAMPOS as $campo) {
            $valor = $datos[$campo] ?? null;

            if (in_array($campo, self::BOOLEANOS, true)) {
                $limpios[$campo] = filter_var($valor, FILTER_VALIDATE_BOOLEAN);

                continue;
            }

            if ($valor instanceof Zona) {
                $valor = $valor->value;
            }

            $valor = is_scalar($valor) ? trim((string) preg_replace('/[ \t]+/u', ' ', (string) $valor)) : null;
            $valor = $valor === '' ? null : $valor;

            if ($valor !== null && array_key_exists($campo, self::CATALOGOS)) {
                $valor = ctype_digit($valor) ? (int) $valor : $valor;
            }

            $limpios[$campo] = $valor;
        }

        if ($limpios['numero_documento'] !== null) {
            // Un documento colombiano es solo dígitos: puntos, comas, espacios y guiones son formato
            // («1.099-888 777» es 1099888777). En los demás el guion puede ser parte del número.
            $sobran = self::tipoDocumento($limpios)?->esColombiano() ? ['.', ' ', ',', '-'] : ['.', ' ', ','];
            $limpios['numero_documento'] = mb_strtoupper(str_replace($sobran, '', (string) $limpios['numero_documento']));
        }

        if ($limpios['correo'] !== null) {
            $limpios['correo'] = mb_strtolower((string) $limpios['correo']);
        }

        if (self::tipoDocumento($limpios)?->esColombiano()) {
            $limpios['nacionalidad_id'] = Pais::where('codigo', (string) config('registro.pais_colombia'))->value('id');
        }

        if ($limpios['es_independiente']) {
            $limpios['empresa_id'] = null;
        }

        return $limpios;
    }

    /**
     * Reglas de los campos. Los archivos (foto y certificado) van en reglasArchivos().
     *
     * @param  array<string, mixed>  $datos  Datos ya normalizados.
     * @return array<string, list<mixed>>
     */
    public static function reglas(array $datos, ?Paciente $paciente = null): array
    {
        $tipo = self::tipoDocumento($datos);
        $documento = $tipo?->esColombiano()
            ? 'regex:/^[0-9]{3,15}$/'
            : 'regex:/^[A-Z0-9-]{3,20}$/';
        $nombre = 'regex:/^[\pL\s\'.-]+$/u';
        $telefono = 'regex:/^[0-9+()\- ]{7,30}$/';

        return [
            'tipo_documento_id' => ['required', 'integer', self::opcion('tipo_documento_id', $paciente)
                ->whereNotIn('codigo', (array) config('registro.documentos_no_paciente'))],
            'numero_documento' => [
                'required', 'string', 'max:20', $documento,
                Rule::unique('pacientes', 'numero_documento')
                    ->where('tipo_documento_id', $datos['tipo_documento_id'] ?? null)
                    ->ignore($paciente),
            ],
            'primer_nombre' => ['required', 'string', 'max:60', $nombre],
            'segundo_nombre' => ['nullable', 'string', 'max:60', $nombre],
            'primer_apellido' => ['required', 'string', 'max:60', $nombre],
            'segundo_apellido' => ['nullable', 'string', 'max:60', $nombre],
            'sexo_id' => ['required', 'integer', self::opcion('sexo_id', $paciente)],
            'nacionalidad_id' => ['required', 'integer', self::opcion('nacionalidad_id', $paciente)],
            'fecha_nacimiento' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'municipio_id' => ['required', 'integer', self::opcion('municipio_id', $paciente)],
            'direccion' => ['required', 'string', 'max:200'],
            'zona' => ['required', Rule::enum(Zona::class)],
            'telefono' => ['required', 'string', $telefono],
            'telefono_secundario' => ['nullable', 'string', $telefono],
            'correo' => ['nullable', 'string', 'email:rfc,filter', 'max:150'],
            'eps_id' => ['required', 'integer', self::opcion('eps_id', $paciente)],
            'arl_id' => ['nullable', 'integer', self::opcion('arl_id', $paciente)],
            'afp_id' => ['nullable', 'integer', self::opcion('afp_id', $paciente)],
            'identidad_genero_id' => ['nullable', 'integer', self::opcion('identidad_genero_id', $paciente)],
            'grupo_etnico_id' => ['nullable', 'integer', self::opcion('grupo_etnico_id', $paciente)],
            'estado_civil_id' => ['nullable', 'integer', self::opcion('estado_civil_id', $paciente)],
            'nivel_educativo_id' => ['nullable', 'integer', self::opcion('nivel_educativo_id', $paciente)],
            'cuoc_id' => ['nullable', 'integer', self::opcion('cuoc_id', $paciente)],
            'composicion_familiar' => ['nullable', 'string', 'max:1000'],
            'tiene_discapacidad' => ['boolean'],
            'es_independiente' => ['boolean'],
            'empresa_id' => ($datos['es_independiente'] ?? false)
                ? ['nullable']
                : ['required', 'integer', self::opcion('empresa_id', $paciente)],
        ];
    }

    /**
     * Reglas de una fila del Excel de importación (HC-F1-07): las mismas del formulario para las columnas del
     * Excel, pero solo exige las obligatorias del Excel (documento, primer nombre y primer apellido); lo demás
     * se completa en la sede. Sin la regla de documento único: un paciente existente se actualiza.
     *
     * @param  array<string, mixed>  $datos  Datos ya normalizados.
     * @return array<string, list<mixed>>
     */
    public static function reglasImportacion(array $datos, ?Paciente $paciente = null): array
    {
        $reglas = self::reglas($datos, $paciente);
        $obligatorios = ColumnasImportacion::obligatorios();
        $resultado = [];

        foreach (ColumnasImportacion::COLUMNAS as $columna) {
            $campo = $columna['campo'];
            $reglasCampo = array_filter($reglas[$campo], fn (mixed $regla) => ! $regla instanceof Unique);

            if (! in_array($campo, $obligatorios, true)) {
                $reglasCampo = array_map(fn (mixed $regla) => $regla === 'required' ? 'nullable' : $regla, $reglasCampo);
            }

            $resultado[$campo] = array_values($reglasCampo);
        }

        return $resultado;
    }

    /**
     * Reglas de la foto (obligatoria si el paciente aún no tiene) y del certificado de discapacidad
     * (opcional, y solo si la discapacidad está marcada).
     *
     * @return array<string, list<string>>
     */
    public static function reglasArchivos(bool $tieneFoto, bool $tieneDiscapacidad): array
    {
        $formatosFoto = implode(',', (array) config('registro.foto_formatos'));
        $formatosCertificado = implode(',', (array) config('registro.certificado_formatos'));

        return [
            'foto' => [$tieneFoto ? 'nullable' : 'required', 'image', "mimes:{$formatosFoto}", 'max:'.(int) config('registro.foto_max_kb')],
            'certificado' => $tieneDiscapacidad
                ? ['nullable', 'file', "mimes:{$formatosCertificado}", 'max:'.(int) config('registro.certificado_max_kb')]
                : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'numero_documento.regex' => 'Escriba solo el número del documento (sin puntos); con documento colombiano, solo dígitos.',
            'numero_documento.unique' => 'Ya existe un paciente con este tipo y número de documento.',
            'primer_nombre.regex' => 'Escriba solo letras.',
            'segundo_nombre.regex' => 'Escriba solo letras.',
            'primer_apellido.regex' => 'Escriba solo letras.',
            'segundo_apellido.regex' => 'Escriba solo letras.',
            'nacionalidad_id.required' => 'Con un documento que no es colombiano, elija la nacionalidad.',
            'fecha_nacimiento.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'telefono.regex' => 'Escriba un teléfono de al menos 7 dígitos (se permiten espacios, guiones, paréntesis y +).',
            'telefono_secundario.regex' => 'Escriba un teléfono de al menos 7 dígitos (se permiten espacios, guiones, paréntesis y +).',
            'empresa_id.required' => 'Elija la empresa actual o marque Independiente.',
            'foto.required' => 'Tome o suba la foto del paciente.',
            'certificado.prohibited' => 'El certificado solo se adjunta si el paciente tiene discapacidad.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function atributos(): array
    {
        return [
            'tipo_documento_id' => 'tipo de documento',
            'numero_documento' => 'número de documento',
            'primer_nombre' => 'primer nombre',
            'segundo_nombre' => 'segundo nombre',
            'primer_apellido' => 'primer apellido',
            'segundo_apellido' => 'segundo apellido',
            'sexo_id' => 'sexo biológico',
            'nacionalidad_id' => 'nacionalidad',
            'fecha_nacimiento' => 'fecha de nacimiento',
            'municipio_id' => 'ciudad',
            'direccion' => 'dirección',
            'zona' => 'zona',
            'telefono' => 'teléfono',
            'telefono_secundario' => 'teléfono secundario',
            'correo' => 'correo',
            'eps_id' => 'EPS',
            'arl_id' => 'ARL',
            'afp_id' => 'AFP',
            'identidad_genero_id' => 'identidad de género',
            'grupo_etnico_id' => 'grupo étnico',
            'estado_civil_id' => 'estado civil',
            'nivel_educativo_id' => 'nivel educativo',
            'cuoc_id' => 'ocupación',
            'composicion_familiar' => 'composición familiar',
            'empresa_id' => 'empresa actual',
            'foto' => 'foto',
            'certificado' => 'certificado de discapacidad',
        ];
    }

    /**
     * Lo que le falta a un registro incompleto (foto y obligatorios vacíos), con su nombre para mostrar.
     *
     * @return list<string>
     */
    public static function faltantes(Paciente $paciente): array
    {
        $atributos = self::atributos();
        $faltan = $paciente->foto_ruta === null ? [$atributos['foto']] : [];

        foreach (self::OBLIGATORIOS as $campo) {
            if ($paciente->getAttribute($campo) === null || $paciente->getAttribute($campo) === '') {
                $faltan[] = $atributos[$campo];
            }
        }

        return $faltan;
    }

    /**
     * El registro está completo si tiene foto y todos los obligatorios (plan §4.2).
     */
    public static function estaCompleto(Paciente $paciente): bool
    {
        if ($paciente->foto_ruta === null) {
            return false;
        }

        foreach (self::OBLIGATORIOS as $campo) {
            if ($paciente->getAttribute($campo) === null || $paciente->getAttribute($campo) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private static function tipoDocumento(array $datos): ?TipoDocumento
    {
        $id = $datos['tipo_documento_id'] ?? null;

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? TipoDocumento::find((int) $id) : null;
    }

    /**
     * La opción existe y está activa, o es la que el paciente ya tenía (aunque hoy esté inactiva).
     */
    private static function opcion(string $campo, ?Paciente $paciente): Exists
    {
        $actual = $paciente?->getAttribute($campo);

        return Rule::exists(self::CATALOGOS[$campo], 'id')->where(function ($consulta) use ($actual) {
            $consulta->where('activo', true);

            if ($actual !== null) {
                $consulta->orWhere('id', $actual);
            }
        });
    }
}
