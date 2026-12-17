<?php

use App\Enums\Rol;
use App\Enums\Zona;
use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\Departamento;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\EstadoCivil;
use App\Models\Catalogos\IdentidadGenero;
use App\Models\Catalogos\Municipio;
use App\Models\Catalogos\NivelEducativo;
use App\Models\Catalogos\TipoDocumento;
use App\Models\Catalogos\TipoExamen;
use App\Models\User;
use App\Support\Catalogos\ManifiestoCatalogos;
use Database\Seeders\CatalogosBaseSeeder;
use Database\Seeders\CatalogosOficialesSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\File;

/*
| Catálogos del registro de pacientes (HC-F1-01; plan §4.2).
*/

const DIRECTORIO_REGISTRO_PRUEBAS = __DIR__.'/../../../storage/framework/testing/catalogos-registro';

function csvRegistro(string $contenido): string
{
    File::ensureDirectoryExists(DIRECTORIO_REGISTRO_PRUEBAS);
    $ruta = DIRECTORIO_REGISTRO_PRUEBAS.'/'.uniqid('catalogo_', true).'.csv';
    file_put_contents($ruta, $contenido);

    return $ruta;
}

function importarRegistro(string $catalogo, string $ruta, array $opciones = [])
{
    return test()->artisan('catalogos:importar', [
        'catalogo' => $catalogo,
        'archivo' => $ruta,
        '--fuente' => 'Fuente de prueba',
        '--version-fuente' => '2026-12',
        ...$opciones,
    ]);
}

const CSV_EPS_REGISTRO = "codigo,nombre,nit,regimen,codigos_alternos,codigos_movilidad\n"
    ."EPS037,NUEVA EPS,900156264,ambos,EPSS41,\n"
    ."EPS010,EPS SURA,800088702,contributivo,,\n";

afterEach(fn () => File::deleteDirectory(DIRECTORIO_REGISTRO_PRUEBAS));

describe('listas internas del registro', function () {
    it('carga identidad de género, estado civil, nivel educativo y tipos de examen, sin pisar ediciones', function () {
        $this->seed(CatalogosBaseSeeder::class);
        EstadoCivil::where('codigo', 'union_libre')->update(['nombre' => 'Unión marital de hecho']);

        $this->seed(CatalogosBaseSeeder::class);

        expect(IdentidadGenero::count())->toBe(6)
            ->and(EstadoCivil::where('codigo', 'union_libre')->sole()->nombre)->toBe('Unión marital de hecho')
            ->and(NivelEducativo::orderBy('orden')->first()?->nombre)->toBe('Ninguno')
            ->and(TipoExamen::orderBy('orden')->get(['codigo', 'especialidad'])->toArray())->toBe([
                ['codigo' => 'tamiz', 'especialidad' => 'Fonoaudiología'],
                ['codigo' => 'voz', 'especialidad' => 'Fonoaudiología'],
            ]);
    });

    it('la zona solo es urbana o rural', function () {
        expect(array_map(fn (Zona $zona) => $zona->etiqueta(), Zona::cases()))->toBe(['Urbana', 'Rural']);
    });
});

describe('opciones para el régimen de excepción (HC-F4-02)', function () {
    it('existen, no se duplican y nadie las desactiva', function (string $modelo, string $codigo, string $nombre) {
        $this->seed([RolesYPermisosSeeder::class, CatalogosBaseSeeder::class]);
        $this->seed(CatalogosBaseSeeder::class);
        $opcion = $modelo::where('codigo', $codigo)->sole();
        $admin = User::factory()->create()->assignRole(Rol::SuperAdmin->value);

        expect($opcion)->nombre->toBe($nombre)->es_del_sistema->toBeTrue()->activo->toBeTrue()
            ->and($admin->can('cambiarEstado', $opcion))->toBeFalse();
    })->with([
        'EPS' => [Eps::class, Eps::CODIGO_MAGISTERIO, 'Magisterio'],
        'ARL' => [Arl::class, Arl::CODIGO_REGIMEN_EXCEPCION, 'Régimen de excepción'],
        'AFP' => [Afp::class, Afp::CODIGO_REGIMEN_EXCEPCION, 'Régimen de excepción'],
    ]);

    it('siguen activas después de importar el listado oficial con --desactivar-ausentes', function (string $catalogo, string $modelo) {
        $this->seed(CatalogosBaseSeeder::class);
        $modelo::create(['codigo' => 'VIEJA', 'nombre' => 'Entidad liquidada']);

        importarRegistro($catalogo, csvRegistro("codigo,nombre\n99-01,Entidad de prueba\n"), ['--desactivar-ausentes' => true])->assertSuccessful();

        expect($modelo::where('codigo', $modelo::CODIGO_REGIMEN_EXCEPCION)->sole()->activo)->toBeTrue()
            ->and($modelo::where('codigo', 'VIEJA')->sole()->activo)->toBeFalse();
    })->with([['arl', Arl::class], ['afp', Afp::class]]);
});

describe('EPS "No recuerda"', function () {
    it('existe como opción del sistema y es idempotente', function () {
        $this->seed(CatalogosBaseSeeder::class);
        $this->seed(CatalogosBaseSeeder::class);

        expect(Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->sole())
            ->nombre->toBe('No recuerda')
            ->es_del_sistema->toBeTrue()
            ->activo->toBeTrue();
    });

    it('recupera la marca de opción del sistema si la fila la perdió', function () {
        Eps::create(['codigo' => Eps::CODIGO_NO_RECUERDA, 'nombre' => 'No recuerda', 'activo' => false]);

        $this->seed(CatalogosBaseSeeder::class);

        expect(Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->sole())
            ->es_del_sistema->toBeTrue()
            ->activo->toBeTrue();
    });

    it('sigue activa después de importar el listado oficial con --desactivar-ausentes', function () {
        $this->seed(CatalogosBaseSeeder::class);
        Eps::create(['codigo' => 'EPS999', 'nombre' => 'EPS liquidada']);

        importarRegistro('eps', csvRegistro(CSV_EPS_REGISTRO), ['--desactivar-ausentes' => true])
            ->expectsTable(['Catálogo', 'Filas', 'Nuevos', 'Actualizados', 'Desactivados'], [['eps', 2, 2, 0, 1]])
            ->assertSuccessful();

        expect(Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->sole()->activo)->toBeTrue()
            ->and(Eps::where('codigo', 'EPS999')->sole()->activo)->toBeFalse();
    });

    it('rechaza un archivo que trae el código reservado', function () {
        $this->seed(CatalogosBaseSeeder::class);

        importarRegistro('eps', csvRegistro(CSV_EPS_REGISTRO."NO-RECUERDA,OTRA COSA,1,ambos,,\n"))
            ->expectsOutputToContain('códigos reservados para opciones del sistema: NO-RECUERDA')
            ->assertFailed();

        expect(Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->sole()->nombre)->toBe('No recuerda')
            ->and(Eps::count())->toBe(count(Eps::opcionesDelSistema()));
    });

    it('no hace que el seeder recargue las EPS en cada db:seed', function () {
        $directorio = DIRECTORIO_REGISTRO_PRUEBAS.'/manifiesto';
        File::ensureDirectoryExists($directorio);
        file_put_contents($directorio.'/eps.csv', CSV_EPS_REGISTRO);
        $manifiesto = new ManifiestoCatalogos($directorio);
        $manifiesto->registrar([
            'catalogo' => 'eps', 'archivo' => 'eps.csv', 'registros' => 2, 'sha256' => hash_file('sha256', $directorio.'/eps.csv'),
            'fuente' => 'Fuente de prueba', 'version_fuente' => '2026-12', 'url' => 'https://example.org', 'licencia' => null,
            'origen' => ['archivo' => 'eps.pdf', 'sha256' => 'x'], 'convertido_en' => '2026-12-10',
        ]);
        $manifiesto->guardar();

        $seeder = new CatalogosOficialesSeeder;
        $seeder->directorio = $directorio;
        app()->instance(CatalogosOficialesSeeder::class, $seeder);

        $this->seed(CatalogosBaseSeeder::class);
        $this->seed(CatalogosOficialesSeeder::class);
        $primeraCarga = Eps::where('codigo', 'EPS037')->sole()->importado_en;

        $this->seed(CatalogosOficialesSeeder::class);

        expect(Eps::where('codigo', 'EPS037')->sole()->importado_en->equalTo($primeraCarga))->toBeTrue()
            ->and(Eps::activos()->count())->toBe(2 + count(Eps::opcionesDelSistema()));
    });
});

describe('DIVIPOLA', function () {
    it('enlaza cada municipio con su departamento y lo busca sin tildes', function () {
        importarRegistro('departamentos', csvRegistro("codigo,nombre\n05,ANTIOQUIA\n11,\"BOGOTÁ, D.C.\"\n"))->assertSuccessful();
        importarRegistro('municipios', csvRegistro("codigo,nombre,departamento\n05001,MEDELLÍN,05\n11001,\"BOGOTÁ, D.C.\",11\n"))->assertSuccessful();

        $bogota = Municipio::activos()->buscar('bogota')->sole();

        expect($bogota->codigo)->toBe('11001')
            ->and($bogota->departamento->nombre)->toBe('BOGOTÁ, D.C.')
            ->and(Departamento::where('codigo', '05')->sole()->municipios->pluck('nombre')->all())->toBe(['MEDELLÍN']);
    });

    it('rechaza municipios de departamentos no importados o que no les pertenecen', function () {
        importarRegistro('municipios', csvRegistro("codigo,nombre,departamento\n05001,MEDELLÍN,05\n"))
            ->expectsOutputToContain('importe primero el catálogo departamentos')
            ->assertFailed();

        importarRegistro('departamentos', csvRegistro("codigo,nombre\n05,ANTIOQUIA\n08,ATLÁNTICO\n"))->assertSuccessful();
        importarRegistro('municipios', csvRegistro("codigo,nombre,departamento\n08001,BARRANQUILLA,05\n"))
            ->expectsOutputToContain('no pertenece al departamento 05')
            ->assertFailed();

        expect(Municipio::count())->toBe(0);
    });
});

describe('tipos de documento', function () {
    beforeEach(function () {
        importarRegistro('tipos-documento', csvRegistro(
            "codigo,nombre\nCC,Cedula de Ciudadania\nTI,Tarjeta de Identidad\nCE,Cedula de Extranjeria\n"
            ."PA,Pasaporte\nPT,Permiso por protección temporal\nNI,Número de identificación tributario NIT\n"
        ))->assertSuccessful();
    });

    it('solo pregunta la nacionalidad cuando el documento no es colombiano', function () {
        $colombianos = TipoDocumento::orderBy('codigo')->get()
            ->mapWithKeys(fn (TipoDocumento $tipo) => [$tipo->codigo => $tipo->esColombiano()])
            ->all();

        expect($colombianos)->toBe(['CC' => true, 'CE' => false, 'NI' => false, 'PA' => false, 'PT' => false, 'TI' => true]);
    });

    it('no ofrece el NIT ni los inactivos al registrar pacientes', function () {
        TipoDocumento::where('codigo', 'PT')->update(['activo' => false]);

        expect(TipoDocumento::paraPacientes()->orderBy('codigo')->pluck('codigo')->all())->toBe(['CC', 'CE', 'PA', 'TI']);
    });

    it('lee de la configuración qué documentos son colombianos', function () {
        config(['registro.documentos_colombianos' => ['CC']]);

        expect(TipoDocumento::where('codigo', 'TI')->sole()->esColombiano())->toBeFalse();
    });
});

describe('configuración del registro', function () {
    it('solo usa códigos que existen en los catálogos oficiales', function () {
        $codigos = function (string $archivo): array {
            $filas = array_map('str_getcsv', file(database_path("seeders/catalogos/{$archivo}"), FILE_IGNORE_NEW_LINES));
            array_shift($filas);

            return array_column($filas, 0);
        };

        expect($codigos('paises.csv'))->toContain(config('registro.pais_colombia'))
            ->and($codigos('tipos-documento.csv'))->toContain(...config('registro.documentos_colombianos'), ...config('registro.documentos_no_paciente'));
    });
});
