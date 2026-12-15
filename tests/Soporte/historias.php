<?php

use App\Actions\Examenes\CerrarExamen;
use App\Domain\Plantillas\TipoCampo;
use App\Enums\EstadoExamen;
use App\Enums\Rol;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\User;
use Database\Factories\OrdenFactory;
use Illuminate\Support\Facades\Storage;

/*
| Historias cerradas completas para las pruebas de documentos, portal y reportes. Lo carga tests/Pest.php.
*/

function pngDePrueba(): string
{
    $imagen = imagecreatetruecolor(60, 20);
    ob_start();
    imagepng($imagen);

    return (string) ob_get_clean();
}

/** Profesional «Ana Torres» con una firma de verdad en el disco (use Storage::fake antes). */
function profesionalConFirma(): Profesional
{
    $usuario = User::factory()->create(['name' => 'Ana Torres'])->assignRole(Rol::Profesional->value);
    $profesional = Profesional::factory()->for($usuario, 'usuario')->create(['registro_profesional' => '52-1234']);
    $firma = pngDePrueba();
    Storage::disk('local')->put('firmas/ana.png', $firma);
    $profesional->forceFill(['firma_ruta' => 'firmas/ana.png', 'firma_sha256' => hash('sha256', $firma)])->save();

    return $profesional;
}

/**
 * Historia cerrada con todos los campos llenos; los textos llevan una marca («SECRETO clave») para encontrarlos.
 *
 * @param  array<string, mixed>  $cambios  Respuestas
 * @param  array<string, mixed>  $widgets
 */
function historiaCerrada(string $tipo, Profesional $profesional, array $cambios = [], array $widgets = []): Examen
{
    $tipoExamen = OrdenFactory::tipoExamen($tipo);
    $empresa = Empresa::firstWhere('nit', '900123456') ?? Empresa::factory()->create(['razon_social' => 'Textiles Ejemplo', 'nit' => '900123456']);
    $orden = Orden::factory()->conTamiz()->create(['empresa_convenio_id' => $empresa->id, 'empresa_usuaria_id' => $empresa->id, 'cargo' => 'Operaria']);
    $examen = $orden->examenes()->sole();
    $examen->forceFill([
        'tipo_examen_id' => $tipoExamen->id, 'estado' => EstadoExamen::EnProceso, 'profesional_id' => $profesional->id,
        'plantilla_id' => PlantillaExamen::vigente($tipoExamen->id)?->id, 'respuestas' => [], 'iniciado_en' => now(),
    ])->save();

    $respuestas = [];
    foreach ($examen->plantilla()->sole()->plantilla()->campos as $campo) {
        $respuestas[$campo->clave] = match ($campo->tipo) {
            TipoCampo::Opcion => array_key_last($campo->opciones),
            TipoCampo::Casillas => array_keys($campo->opciones),
            TipoCampo::Numero => 7,
            TipoCampo::Fecha => '2020-02-01',
            TipoCampo::Filas => [['empresa' => 'SECRETO empresa anterior', 'cargo' => 'SECRETO cargo anterior']],
            default => "SECRETO {$campo->clave}",
        };
    }

    $cie11 = Cie11::firstOrCreate(['codigo' => 'AB37'], ['nombre' => 'SECRETO diagnóstico once', 'uri' => 'http://id.who.int/icd/prueba', 'capitulo' => '10', 'es_hoja' => true, 'es_residual' => false]);
    $cie10 = Cie10::firstOrCreate(['codigo' => 'H833'], ['nombre' => 'SECRETO diagnóstico diez']);
    $equipo = Equipo::query()->first() ?? Equipo::create(['nombre' => 'Audiómetro 1', 'serie' => 'A-1042', 'calibrado_en' => '2026-02-10', 'vence_en' => '2027-02-10']);

    return app(CerrarExamen::class)($examen->fresh(), [...$respuestas, ...$cambios], 0, $widgets + [
        'equipo_id' => $equipo->id,
        'umbrales' => array_fill_keys(['derecho', 'izquierdo'], array_fill_keys(config('clinico.audiometria.frecuencias'), ['db' => '15', 'modo' => 'normal'])),
        'vhi10' => array_fill_keys(range(1, 10), '1'),
        'diagnosticos' => [['cie11_id' => (string) $cie11->id, 'cie10_id' => (string) $cie10->id, 'tipo' => 'confirmado_nuevo', 'origen' => 'laboral', 'observaciones' => 'SECRETO observación']],
    ]);
}
