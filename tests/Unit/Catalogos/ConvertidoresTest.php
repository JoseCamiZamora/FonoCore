<?php

use App\Support\Catalogos\Convertidores\ConvertidorCie11;
use App\Support\Catalogos\Convertidores\ConvertidorCuoc;
use App\Support\Catalogos\Convertidores\ConvertidorDivipola;
use App\Support\Catalogos\Convertidores\ConvertidorEpsMinsalud;
use App\Support\Catalogos\Convertidores\ConvertidorTablaSispro;
use App\Support\Catalogos\LectorXlsx;

/*
| Los convertidores solo cambian el formato del archivo oficial: los códigos y nombres salen tal cual.
| Las muestras reproducen la estructura real de cada fuente (OMS 2026-01, DANE CUOC 2026, SISPRO CIE10).
*/

function tsvCie11(array $filas): string
{
    $encabezado = "Foundation URI\tLinearization URI\tCode\tBlockId\tTitleEN\tTitle\tClassKind\tDepthInKind\tIsResidual\tChapterNo\tBrowserLink\tisLeaf\tPrimary tabulation\tVersion:2026 Jan 17 - 05:30 UTC";

    return "\xEF\xBB\xBF".$encabezado."\r\n".implode("\r\n", array_map(fn (array $f) => implode("\t", $f), $filas))."\r\n";
}

function filaCie11(string $codigo, string $tituloEs, string $tipo, string $capitulo, string $hoja = 'True', string $residual = 'False', string $tituloEn = '"x"'): array
{
    return ['http://id.who.int/icd/entity/1', 'http://id.who.int/icd/release/11/mms/'.crc32($codigo.$tipo), $codigo, '', $tituloEn, $tituloEs, $tipo, '1', $residual, $capitulo, '"=hyperlink(""x"",""browser"")"', $hoja, ''];
}

function tablaDinamicaCuoc(array $registros): array
{
    $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $oc = array_values(array_unique(array_column($registros, 0)));
    $den = array_values(array_unique(array_column($registros, 1)));
    $items = fn (array $valores) => implode('', array_map(fn ($v) => '<s v="'.htmlspecialchars($v).'"/>', $valores));

    $definicion = "<pivotCacheDefinition {$ns}><cacheFields count=\"2\">"
        .'<cacheField name="OC"><sharedItems>'.$items($oc).'</sharedItems></cacheField>'
        .'<cacheField name="DEN"><sharedItems>'.$items($den).'</sharedItems></cacheField>'
        .'</cacheFields></pivotCacheDefinition>';

    $filas = implode('', array_map(
        fn (array $r) => '<r><x v="'.array_search($r[0], $oc, true).'"/><x v="'.array_search($r[1], $den, true).'"/></r>',
        $registros,
    ));

    return [$definicion, "<pivotCacheRecords {$ns}>{$filas}</pivotCacheRecords>"];
}

/** Reproduce el Excel de SISPRO, que usa el prefijo "x:" en todos los elementos. */
function hojaSispro(array $filas): array
{
    $cadenas = [];
    $xmlFilas = '';
    foreach ($filas as $i => $fila) {
        $celdas = '';
        foreach (array_values($fila) as $j => $valor) {
            $indice = array_search($valor, $cadenas, true);
            if ($indice === false) {
                $cadenas[] = $valor;
                $indice = count($cadenas) - 1;
            }
            $celdas .= '<x:c r="'.chr(65 + $j).($i + 1).'" t="s"><x:v>'.$indice.'</x:v></x:c>';
        }
        $xmlFilas .= '<x:row r="'.($i + 1).'">'.$celdas.'</x:row>';
    }
    $ns = 'xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $si = implode('', array_map(fn ($c) => '<x:si><x:t>'.htmlspecialchars($c).'</x:t></x:si>', $cadenas));

    return ["<x:worksheet {$ns}><x:sheetData>{$xmlFilas}</x:sheetData></x:worksheet>", "<x:sst {$ns}>{$si}</x:sst>"];
}

describe('CIE-11 (OMS)', function () {
    it('toma solo las categorías con código de los capítulos 01 a 25 y conserva código, título y URI', function () {
        $filas = (new ConvertidorCie11)->desdeTsv(tsvCie11([
            filaCie11('', '"Enfermedades del oído o de la apófisis mastoides"', 'chapter', '10', 'False'),
            filaCie11('', '"- Trastornos con deficiencia auditiva"', 'block', '10', 'False'),
            filaCie11('AB37', '"- - Efectos del ruido en el oído interno"', 'category', '10'),
            filaCie11('MA82.Z', '"- - - - Alteraciones de la voz, sin especificación"', 'category', '21', 'True', 'True'),
            filaCie11('MA82.1', '"- - - - Disfonía"', 'category', '21', 'False'),
            filaCie11('SK01', '', 'category', '26'),
            filaCie11('XA0060', '"- - Pierna"', 'category', 'X'),
            filaCie11('VA00', '"- Funciones mentales"', 'category', 'V'),
        ]));

        expect(array_column($filas, 'codigo'))->toBe(['AB37', 'MA82.Z', 'MA82.1'])
            ->and($filas[0])->toBe([
                'codigo' => 'AB37',
                'nombre' => 'Efectos del ruido en el oído interno',
                'uri' => 'http://id.who.int/icd/release/11/mms/'.crc32('AB37category'),
                'capitulo' => '10',
                'es_hoja' => 'true',
                'es_residual' => 'false',
            ])
            ->and($filas[1]['es_residual'])->toBe('true')
            ->and($filas[2]['es_hoja'])->toBe('false');
    });

    it('usa el título oficial en inglés cuando la OMS no publica traducción, y lo reporta', function () {
        $convertidor = new ConvertidorCie11;
        $filas = $convertidor->desdeTsv(tsvCie11([
            filaCie11('QA47.6', '"- - - -"', 'category', '24', 'False', 'False', '"- - - - Multiple other than twins, born in hospital"'),
        ]));

        expect($filas[0]['nombre'])->toBe('Multiple other than twins, born in hospital')
            ->and($convertidor->sinTraduccion())->toBe(['QA47.6']);
    });

    it('falla si la OMS cambia las columnas del archivo', function () {
        (new ConvertidorCie11)->desdeTsv("Code\tTitle\nAB37\tRuido\n");
    })->throws(RuntimeException::class, 'Linearization URI');
});

describe('CUOC (DANE)', function () {
    it('separa ocupaciones y denominaciones desde la caché de la tabla dinámica', function () {
        $resultado = (new ConvertidorCuoc)->desdeTablaDinamica(...tablaDinamicaCuoc([
            ['22660 Fonoaudiólogos y terapeutas del lenguaje', '22660.004 Audiólogo ocupacional / Audióloga ocupacional'],
            ['22660 Fonoaudiólogos y terapeutas del lenguaje', '22660.001 Audiólogo / Audióloga'],
            ['01100 Oficiales de las Fuerzas Militares', '01100.002 Almirante de la Armada Nacional'],
        ]));

        expect($resultado['cuoc.csv'])->toBe([
            ['codigo' => '01100', 'nombre' => 'Oficiales de las Fuerzas Militares'],
            ['codigo' => '22660', 'nombre' => 'Fonoaudiólogos y terapeutas del lenguaje'],
        ])->and(array_column($resultado['cuoc-denominaciones.csv'], 'codigo'))->toBe(['01100.002', '22660.001', '22660.004'])
            ->and($resultado['cuoc-denominaciones.csv'][2])->toBe([
                'codigo' => '22660.004',
                'nombre' => 'Audiólogo ocupacional / Audióloga ocupacional',
                'ocupacion' => '22660',
            ]);
    });

    it('rechaza una denominación que no pertenece a su ocupación', function () {
        (new ConvertidorCuoc)->desdeTablaDinamica(...tablaDinamicaCuoc([
            ['22660 Fonoaudiólogos', '01100.002 Almirante'],
        ]));
    })->throws(RuntimeException::class, 'no pertenece a la ocupación 22660');

    it('rechaza códigos con formato inesperado', function () {
        (new ConvertidorCuoc)->desdeTablaDinamica(...tablaDinamicaCuoc([
            ['2266 Fonoaudiólogos', '2266.001 Audiólogo'],
        ]));
    })->throws(RuntimeException::class, 'no se reconoce el código');
});

describe('tablas de referencia de SISPRO', function () {
    it('toma código y nombre de los códigos habilitados', function () {
        $filas = ConvertidorTablaSispro::cie10()->desdeHoja(...hojaSispro([
            ['Tabla', 'Codigo', 'Nombre', 'Descripcion', 'Habilitado'],
            ['CIE10', 'H833', 'EFECTOS DEL RUIDO SOBRE EL OIDO INTERNO', 'OTROS TRASTORNOS DEL OIDO INTERNO', 'SI'],
            ['CIE10', 'R490', 'DISFONIA', 'ALTERACIONES DE LA VOZ', 'SI'],
            ['CIE10', 'U999', 'CODIGO RETIRADO', 'X', 'NO'],
        ]));

        expect($filas)->toBe([
            ['codigo' => 'H833', 'nombre' => 'EFECTOS DEL RUIDO SOBRE EL OIDO INTERNO'],
            ['codigo' => 'R490', 'nombre' => 'DISFONIA'],
        ]);
    });

    it('rechaza otra tabla de referencia de SISPRO', function () {
        ConvertidorTablaSispro::cie10()->desdeHoja(...hojaSispro([
            ['Tabla', 'Codigo', 'Nombre', 'Habilitado'],
            ['CUPSRips', '890201', 'CONSULTA', 'SI'],
        ]));
    })->throws(RuntimeException::class, 'no es la tabla de referencia CIE10');
    it('toma la razón social como nombre de ARL y AFP, sin NIT', function () {
        $filas = ConvertidorTablaSispro::arl()->desdeHoja(...hojaSispro([
            ['Tabla', 'Codigo', 'Nombre', 'Descripcion', 'Habilitado'],
            ['ARL', '14-23', 'POSITIVA', 'POSITIVA COMPAÑIA DE SEGUROS', 'SI'],
        ]));

        expect($filas)->toBe([['codigo' => '14-23', 'nombre' => 'POSITIVA COMPAÑIA DE SEGUROS']]);
    });

    it('no confunde la tabla AFP con la ARL', function () {
        ConvertidorTablaSispro::afp()->desdeHoja(...hojaSispro([
            ['Tabla', 'Codigo', 'Nombre', 'Descripcion', 'Habilitado'],
            ['ARL', '14-23', 'POSITIVA', 'POSITIVA COMPAÑIA DE SEGUROS', 'SI'],
        ]));
    })->throws(RuntimeException::class, 'no es la tabla de referencia AFP');

    it('toma el sexo biológico de la columna Nombre (Hombre/Mujer), no la Descripcion', function () {
        $filas = ConvertidorTablaSispro::sexos()->desdeHoja(...hojaSispro([
            ['Tabla', 'Codigo', 'Nombre', 'Descripcion', 'Habilitado'],
            ['Sexo', 'H', 'Hombre', 'Masculino', 'SI'],
            ['Sexo', 'M', 'Mujer', 'Femenino', 'SI'],
        ]));

        expect($filas)->toBe([['codigo' => 'H', 'nombre' => 'Hombre'], ['codigo' => 'M', 'nombre' => 'Mujer']]);
    });

    it('deja fuera NV, el certificado de nacido vivo repetido, y conserva CN', function () {
        $filas = ConvertidorTablaSispro::tiposDocumento()->desdeHoja(...hojaSispro([
            ['Tabla', 'Codigo', 'Nombre', 'Descripcion', 'Habilitado'],
            ['TipoIdPISIS', 'CN', 'Certificado de nacido vivo', '', 'SI'],
            ['TipoIdPISIS', 'NV', 'Certificado nacido vivo', '', 'SI'],
        ]));

        expect($filas)->toBe([['codigo' => 'CN', 'nombre' => 'Certificado de nacido vivo']]);
    });

    it('lee tipos de documento, países y grupos étnicos, sin los deshabilitados', function () {
        $hoja = fn (string $tabla, array $fila) => hojaSispro([['Tabla', 'Codigo', 'Nombre', 'Descripcion', 'Habilitado'], [$tabla, ...$fila]]);

        expect(ConvertidorTablaSispro::tiposDocumento()->desdeHoja(...$hoja('TipoIdPISIS', ['CC', 'Cedula de Ciudadania', '', 'SI'])))
            ->toBe([['codigo' => 'CC', 'nombre' => 'Cedula de Ciudadania']])
            ->and(ConvertidorTablaSispro::paises()->desdeHoja(...$hoja('Pais', ['170', 'COLOMBIA', 'COLOMBIA', 'SI'])))
            ->toBe([['codigo' => '170', 'nombre' => 'COLOMBIA']])
            ->and(ConvertidorTablaSispro::gruposEtnicos()->desdeHoja(...$hoja('GrupoEtnico', ['7', 'Otro', '', 'NO'])))
            ->toBe([]);
    });
});

describe('DIVIPOLA (DANE)', function () {
    $encabezado = 'Código Departamento,Nombre Departamento,Código Municipio,Nombre Municipio,Tipo: Municipio / Isla / Área no municipalizada,longitud,Latitud';

    it('separa departamentos y municipios, ordenados por código y con los nombres tal cual', function () use ($encabezado) {
        $resultado = (new ConvertidorDivipola)->desdeCsv("\xEF\xBB\xBF".$encabezado."\r\n"
            .'11,"BOGOTÁ, D.C.",11001,"BOGOTÁ, D.C.",Municipio,"-74,106992","4,649251"'."\r\n"
            .'05,ANTIOQUIA,05002,ABEJORRAL,Municipio,"-75,428739","5,789315"'."\r\n"
            .'05,ANTIOQUIA,05001,MEDELLÍN,Municipio,"-75,581775","6,246631"'."\r\n");

        expect($resultado['departamentos.csv'])->toBe([
            ['codigo' => '05', 'nombre' => 'ANTIOQUIA'],
            ['codigo' => '11', 'nombre' => 'BOGOTÁ, D.C.'],
        ])->and($resultado['municipios.csv'])->toBe([
            ['codigo' => '05001', 'nombre' => 'MEDELLÍN', 'departamento' => '05'],
            ['codigo' => '05002', 'nombre' => 'ABEJORRAL', 'departamento' => '05'],
            ['codigo' => '11001', 'nombre' => 'BOGOTÁ, D.C.', 'departamento' => '11'],
        ]);
    });

    it('rechaza un municipio que no pertenece a su departamento', function () use ($encabezado) {
        (new ConvertidorDivipola)->desdeCsv($encabezado."\n05,ANTIOQUIA,08001,BARRANQUILLA,Municipio,0,0\n");
    })->throws(RuntimeException::class, 'no pertenece al departamento 05');

    it('rechaza códigos sin el formato de la DIVIPOLA', function () use ($encabezado) {
        (new ConvertidorDivipola)->desdeCsv($encabezado."\n5,ANTIOQUIA,5001,MEDELLÍN,Municipio,0,0\n");
    })->throws(RuntimeException::class, 'formato inesperado');

    it('falla si el DANE cambia las columnas', function () {
        (new ConvertidorDivipola)->desdeCsv("Departamento,Municipio\n05,05001\n");
    })->throws(RuntimeException::class, 'no tiene la columna');
});

describe('EPS vigentes (Ministerio de Salud)', function () {
    /** Texto como sale del PDF del 5 de junio de 2025: filas partidas en varias líneas. */
    $texto = <<<'TXT'
        Título: EPS VIGENTES DEL REGIMEN CONTRIBUTIVO Y SUBSIDIADO – SGSSS
        No. ENTIDAD
        CÓDIGO
        CÓDIGO_MOVILIDAD NIT
        RÉGIMEN
        1 COOSALUD EPS-S
        ESS024 - EPS042
        ESSC24 - EPSS42
        900226715 AMBOS REGÍMENES
        2 EPM - EMPRESAS PUBLICAS DE MEDELLIN
        EAS016
        N/A
        890904996 CONTRIBUTIVO
        3
        FONDO DE PASIVO SOCIAL DE FERROCARRILES
        NACIONALES DE COLOMBIA EAS027
        N/A
        800112806 CONTRIBUTIVO
        4 ASMET  SALUD
        ESS062
        ESSC62
        900935126 SUBSIDIADO
        TXT;

    it('deja una fila por entidad: primer código principal y el resto como referencia', function () use ($texto) {
        $filas = (new ConvertidorEpsMinsalud)->desdeTexto($texto);

        expect($filas)->toHaveCount(4)
            ->and($filas[0])->toBe([
                'codigo' => 'ESS024',
                'nombre' => 'COOSALUD EPS-S',
                'nit' => '900226715',
                'regimen' => 'ambos',
                'codigos_alternos' => 'EPS042',
                'codigos_movilidad' => 'ESSC24, EPSS42',
            ])
            ->and($filas[1])->toMatchArray(['codigo' => 'EAS016', 'nombre' => 'EPM - EMPRESAS PUBLICAS DE MEDELLIN', 'codigos_movilidad' => ''])
            ->and($filas[2])->toMatchArray(['codigo' => 'EAS027', 'nombre' => 'FONDO DE PASIVO SOCIAL DE FERROCARRILES NACIONALES DE COLOMBIA'])
            ->and($filas[3])->toMatchArray(['codigo' => 'ESS062', 'nombre' => 'ASMET SALUD', 'regimen' => 'subsidiado']);
    });

    it('detecta filas que no se pudieron leer', function () use ($texto) {
        (new ConvertidorEpsMinsalud)->desdeTexto(str_replace('900226715', '9002267', $texto));
    })->throws(RuntimeException::class, 'Se esperaba la fila 2 del listado y se leyó la 3');

    it('rechaza un texto que no es el listado', function () {
        (new ConvertidorEpsMinsalud)->desdeTexto('Otro documento');
    })->throws(RuntimeException::class, 'encabezado del listado de EPS');
});

it('lee hojas de Excel con y sin prefijo de namespace', function () {
    $sinPrefijo = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1"><c r="A1" t="inlineStr"><is><t>codigo</t></is></c><c r="C1"><v>7</v></c></row>'
        .'</sheetData></worksheet>';

    expect(LectorXlsx::filasDeHoja($sinPrefijo, null))->toBe([['codigo', '', '7']]);
});
