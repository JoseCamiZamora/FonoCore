<?php

namespace App\Support\Pacientes;

/**
 * Columnas del Excel de importación de pacientes (HC-F1-07), en un solo lugar para la plantilla y la lectura.
 *
 * Cada columna: encabezado de la plantilla, campo del paciente, si es obligatoria en el Excel, la lista de
 * valores (catálogo) que muestra la plantilla y una ayuda. Al leer, los encabezados se comparan sin tildes,
 * mayúsculas, asteriscos ni lo que va entre paréntesis.
 */
final class ColumnasImportacion
{
    /**
     * @var list<array{encabezado: string, campo: string, obligatoria: bool, lista: string|null, ayuda: string}>
     */
    public const COLUMNAS = [
        ['encabezado' => 'Tipo de documento', 'campo' => 'tipo_documento_id', 'obligatoria' => true, 'lista' => 'tipos_documento', 'ayuda' => 'Elija de la lista (por ejemplo, Cédula de ciudadanía).'],
        ['encabezado' => 'Número de documento', 'campo' => 'numero_documento', 'obligatoria' => true, 'lista' => null, 'ayuda' => 'Sin puntos ni espacios. Con documento colombiano, solo dígitos.'],
        ['encabezado' => 'Primer nombre', 'campo' => 'primer_nombre', 'obligatoria' => true, 'lista' => null, 'ayuda' => 'Solo letras.'],
        ['encabezado' => 'Segundo nombre', 'campo' => 'segundo_nombre', 'obligatoria' => false, 'lista' => null, 'ayuda' => ''],
        ['encabezado' => 'Primer apellido', 'campo' => 'primer_apellido', 'obligatoria' => true, 'lista' => null, 'ayuda' => 'Solo letras.'],
        ['encabezado' => 'Segundo apellido', 'campo' => 'segundo_apellido', 'obligatoria' => false, 'lista' => null, 'ayuda' => ''],
        ['encabezado' => 'Sexo biológico', 'campo' => 'sexo_id', 'obligatoria' => false, 'lista' => 'sexos', 'ayuda' => 'Elija de la lista.'],
        ['encabezado' => 'Fecha de nacimiento (AAAA-MM-DD)', 'campo' => 'fecha_nacimiento', 'obligatoria' => false, 'lista' => null, 'ayuda' => 'Por ejemplo, 1990-05-20. También sirve una celda con formato de fecha.'],
        ['encabezado' => 'Nacionalidad', 'campo' => 'nacionalidad_id', 'obligatoria' => false, 'lista' => 'paises', 'ayuda' => 'Solo si el documento no es colombiano. Elija de la lista.'],
        ['encabezado' => 'Ciudad (código DIVIPOLA)', 'campo' => 'municipio_id', 'obligatoria' => false, 'lista' => null, 'ayuda' => 'Código de 5 dígitos del DANE (por ejemplo, 11001 para Bogotá, 05001 para Medellín).'],
        ['encabezado' => 'Dirección', 'campo' => 'direccion', 'obligatoria' => false, 'lista' => null, 'ayuda' => ''],
        ['encabezado' => 'Zona', 'campo' => 'zona', 'obligatoria' => false, 'lista' => 'zonas', 'ayuda' => 'Urbana o Rural.'],
        ['encabezado' => 'Teléfono', 'campo' => 'telefono', 'obligatoria' => false, 'lista' => null, 'ayuda' => 'Al menos 7 dígitos.'],
        ['encabezado' => 'Teléfono secundario', 'campo' => 'telefono_secundario', 'obligatoria' => false, 'lista' => null, 'ayuda' => ''],
        ['encabezado' => 'Correo', 'campo' => 'correo', 'obligatoria' => false, 'lista' => null, 'ayuda' => ''],
        ['encabezado' => 'EPS', 'campo' => 'eps_id', 'obligatoria' => false, 'lista' => 'eps', 'ayuda' => 'Elija de la lista. Si no sabe, «No recuerda»; si es docente del Estado, «Magisterio».'],
        ['encabezado' => 'ARL', 'campo' => 'arl_id', 'obligatoria' => false, 'lista' => 'arl', 'ayuda' => 'Elija de la lista o déjela vacía.'],
        ['encabezado' => 'AFP', 'campo' => 'afp_id', 'obligatoria' => false, 'lista' => 'afp', 'ayuda' => 'Elija de la lista o déjela vacía.'],
    ];

    /**
     * Campos que deben venir en cada fila del Excel. El resto se completa en la sede.
     *
     * @return list<string>
     */
    public static function obligatorios(): array
    {
        return array_values(array_map(
            fn (array $columna) => $columna['campo'],
            array_filter(self::COLUMNAS, fn (array $columna) => $columna['obligatoria']),
        ));
    }

    /**
     * Encabezado tal como se ve en la plantilla, con * si es obligatoria.
     *
     * @param  array{encabezado: string, campo: string, obligatoria: bool, lista: string|null, ayuda: string}  $columna
     */
    public static function encabezado(array $columna): string
    {
        return $columna['encabezado'].($columna['obligatoria'] ? ' *' : '');
    }

    /**
     * Encabezado normalizado para comparar: sin tildes, en minúsculas, sin asteriscos ni paréntesis.
     */
    public static function normalizar(string $encabezado): string
    {
        $texto = (string) preg_replace('/\(.*?\)|\*/u', '', $encabezado);
        $texto = strtr(mb_strtolower(trim($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    /**
     * Campo de cada posición de columna según la fila de encabezados del archivo. Las columnas que no
     * reconoce se ignoran.
     *
     * @param  list<mixed>  $encabezados
     * @return array<int, string> posición => campo
     */
    public static function mapa(array $encabezados): array
    {
        $porNombre = [];
        foreach (self::COLUMNAS as $columna) {
            $porNombre[self::normalizar($columna['encabezado'])] = $columna['campo'];
        }

        $mapa = [];
        foreach ($encabezados as $posicion => $encabezado) {
            $clave = self::normalizar(is_scalar($encabezado) ? (string) $encabezado : '');
            if (isset($porNombre[$clave])) {
                $mapa[(int) $posicion] = $porNombre[$clave];
            }
        }

        return $mapa;
    }
}
