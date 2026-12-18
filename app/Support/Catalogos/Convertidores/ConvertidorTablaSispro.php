<?php

namespace App\Support\Catalogos\Convertidores;

use App\Support\Catalogos\LectorXlsx;
use RuntimeException;

/**
 * Tablas de referencia de SISPRO (Ministerio de Salud) exportadas a Excel desde
 * https://web.sispro.gov.co/WebPublico/Consultas/ConsultarDetalleReferenciaBasica.aspx?Code=<TABLA>.
 * Todas tienen las columnas Tabla, Codigo, Nombre, Descripcion, Habilitado... Se toman solo los habilitados.
 *
 * - CIE10: el nombre es la columna "Nombre" (códigos de 4 caracteres: "H833"; los de 3 llevan X, "I10X").
 * - ARL y AFP: el nombre es la razón social ("Descripcion"); el nombre corto se repite (dos "ISS").
 *   SISPRO no publica el NIT en estas tablas.
 * - TipoIdPISIS, Pais, Sexo y GrupoEtnico: el nombre es la columna "Nombre" (en Sexo, "Descripcion" dice
 *   "Masculino/Femenino" y "Nombre" dice "Hombre/Mujer", que es el sexo biológico que pide el registro).
 * - TipoIdPISIS trae dos veces el certificado de nacido vivo: "CN Certificado de nacido vivo" y
 *   "NV Certificado nacido vivo". Se conserva CN y NV no se convierte (decisión del 18 dic 2026), así que
 *   al importar queda inactivo y no vuelve a activarse con cada db:seed.
 */
final class ConvertidorTablaSispro implements Convertidor
{
    public function __construct(
        private readonly string $tabla,
        private readonly string $archivoCsv,
        private readonly string $columnaNombre,
        /** @var array<string, string> Código repetido que no se convierte => código que se conserva en su lugar. */
        private readonly array $repetidos = [],
    ) {}

    public static function cie10(): self
    {
        return new self('CIE10', 'cie10.csv', 'Nombre');
    }

    public static function arl(): self
    {
        return new self('ARL', 'arl.csv', 'Descripcion');
    }

    public static function afp(): self
    {
        return new self('AFP', 'afp.csv', 'Descripcion');
    }

    public static function tiposDocumento(): self
    {
        return new self('TipoIdPISIS', 'tipos-documento.csv', 'Nombre', ['NV' => 'CN']);
    }

    public static function paises(): self
    {
        return new self('Pais', 'paises.csv', 'Nombre');
    }

    public static function sexos(): self
    {
        return new self('Sexo', 'sexos.csv', 'Nombre');
    }

    public static function gruposEtnicos(): self
    {
        return new self('GrupoEtnico', 'grupos-etnicos.csv', 'Nombre');
    }

    public function convertir(string $rutaOrigen): array
    {
        $cadenas = LectorXlsx::existeEntrada($rutaOrigen, 'xl/sharedStrings.xml')
            ? LectorXlsx::entrada($rutaOrigen, 'xl/sharedStrings.xml')
            : null;

        return [$this->archivoCsv => $this->desdeHoja(LectorXlsx::entrada($rutaOrigen, 'xl/worksheets/sheet1.xml'), $cadenas)];
    }

    /**
     * @return list<array<string, string>>
     */
    public function desdeHoja(string $xmlHoja, ?string $xmlCadenas): array
    {
        $filas = LectorXlsx::filasDeHoja($xmlHoja, $xmlCadenas);
        $posicion = array_flip(array_map('trim', array_shift($filas) ?? []));

        foreach (['Tabla', 'Codigo', $this->columnaNombre, 'Habilitado'] as $columna) {
            if (! isset($posicion[$columna])) {
                throw new RuntimeException("El Excel de SISPRO no tiene la columna \"{$columna}\".");
            }
        }

        $resultado = [];
        foreach ($filas as $numero => $fila) {
            $valor = fn (string $columna): string => trim($fila[$posicion[$columna]] ?? '');

            if ($valor('Tabla') !== $this->tabla) {
                throw new RuntimeException('Fila '.($numero + 2)." del Excel: el archivo no es la tabla de referencia {$this->tabla} de SISPRO.");
            }
            if (strcasecmp($valor('Habilitado'), 'SI') !== 0 || isset($this->repetidos[$valor('Codigo')])) {
                continue;
            }

            $resultado[] = ['codigo' => $valor('Codigo'), 'nombre' => $valor($this->columnaNombre)];
        }

        return $resultado;
    }
}
