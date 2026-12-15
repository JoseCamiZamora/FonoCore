<?php

namespace Database\Seeders;

use App\Actions\Consentimientos\RegistrarConsentimiento;
use App\Actions\Empresas\CrearEmpresa;
use App\Actions\Ordenes\CrearOrden;
use App\Actions\Pacientes\RegistrarPaciente;
use App\Enums\Rol;
use App\Enums\TipoTextoLegal;
use App\Enums\Zona;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\Municipio;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoDocumento;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\TipoExamen;
use App\Models\Catalogos\Turno;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\TextoLegal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SOLO DESARROLLO Y PRUEBAS (HC-F1-08). Personas y empresas inventadas, para recorrer F1 sin digitar todo:
 *
 * - Laura: empleada, orden con Tamiz y Voz y consentimiento firmado.
 * - Carlos: independiente, orden con Tamiz y consentimiento pendiente.
 * - Sofía: menor de edad, orden con Voz y acompañante; consentimiento pendiente.
 * - Marta: registro incompleto (sin foto), como queda un paciente importado por Excel.
 * - Dos audiómetros (HC-F3-03): uno con la calibración vigente y otro vencido, para ver el aviso.
 *
 * Pasa por las mismas Acciones que las pantallas, así que los datos cumplen las reglas vigentes. Se siembra
 * una sola vez: si ya existe el usuario de ejemplo, no hace nada. Ese usuario nace con una contraseña al azar
 * que nadie conoce; para entrar con él se usa "¿Olvidó su contraseña?" (en local, el correo queda en el log).
 */
class DatosEjemploSeeder extends Seeder
{
    public const CORREO_REGISTRADOR = 'registro@ejemplo.test';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DatosEjemploSeeder solo se ejecuta en local y pruebas.');
        }

        if (User::where('email', self::CORREO_REGISTRADOR)->exists()) {
            return;
        }

        DB::transaction(function () {
            $registrador = User::create([
                'name' => 'Registro de Ejemplo',
                'email' => self::CORREO_REGISTRADOR,
                'password' => Str::random(40),
            ]);
            $registrador->assignRole(Rol::Registrador->value);

            $textiles = $this->empresa('Textiles de Ejemplo S.A.S.', '900000001');
            $this->empresa('Temporales de Ejemplo S.A.S.', '900000002');

            $laura = $this->paciente([
                'numero_documento' => '1000000001', 'primer_nombre' => 'Laura', 'primer_apellido' => 'Prueba',
                'fecha_nacimiento' => '1990-05-14', 'empresa_id' => $textiles->id,
            ]);
            $orden = $this->orden($laura, ['tamiz', 'voz'], ['empresa_convenio_id' => $textiles->id, 'cargo' => 'Operaria de telares', 'area' => 'Producción']);
            $this->firmar($orden, $registrador);

            $carlos = $this->paciente([
                'numero_documento' => '1000000002', 'primer_nombre' => 'Carlos', 'primer_apellido' => 'Prueba',
                'sexo_id' => $this->sexo('H'), 'fecha_nacimiento' => '1978-11-02', 'es_independiente' => true,
            ]);
            $this->orden($carlos, ['tamiz'], ['cargo' => 'Carpintero']);

            $sofia = $this->paciente([
                'tipo_documento_id' => $this->tipoDocumento('TI'), 'numero_documento' => '1000000003',
                'primer_nombre' => 'Sofía', 'primer_apellido' => 'Prueba',
                'fecha_nacimiento' => now()->subYears(16)->subMonth()->format('Y-m-d'), 'empresa_id' => $textiles->id,
            ]);
            $this->orden($sofia, ['voz'], [
                'empresa_convenio_id' => $textiles->id, 'cargo' => 'Aprendiz de ventas',
                'acompanante_nombre' => 'Elena Prueba', 'acompanante_documento' => '1000000004',
                'acompanante_parentesco' => 'Madre', 'acompanante_telefono' => '300 000 0004',
            ]);

            $marta = new Paciente([
                'tipo_documento_id' => $this->tipoDocumento('CC'), 'numero_documento' => '1000000005',
                'primer_nombre' => 'Marta', 'primer_apellido' => 'Prueba', 'empresa_id' => $textiles->id,
                'es_independiente' => false,
            ]);
            $marta->registro_completo = false;
            $marta->save();

            Equipo::create(['nombre' => 'Audiómetro de ejemplo 1', 'serie' => 'EJ-0001', 'calibrado_en' => now()->subMonths(2), 'vence_en' => now()->addMonths(10)]);
            Equipo::create(['nombre' => 'Audiómetro de ejemplo 2', 'serie' => 'EJ-0002', 'calibrado_en' => now()->subMonths(14), 'vence_en' => now()->subMonths(2)]);
        });
    }

    private function empresa(string $razonSocial, string $nit): Empresa
    {
        return app(CrearEmpresa::class)([
            'razon_social' => $razonSocial,
            'nit' => $nit,
            'representante_legal' => 'Representante de Ejemplo',
            'telefono' => '601 000 0000',
            'direccion' => 'Calle 1 # 2-3, Bogotá',
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function paciente(array $datos): Paciente
    {
        $ruta = (string) tempnam(sys_get_temp_dir(), 'fonocore');

        try {
            $this->dibujarFoto($ruta);

            return app(RegistrarPaciente::class)($datos + [
                'tipo_documento_id' => $this->tipoDocumento('CC'),
                'sexo_id' => $this->sexo('M'),
                'municipio_id' => Municipio::where('codigo', '11001')->valueOrFail('id'),
                'direccion' => 'Calle 1 # 2-3',
                'zona' => Zona::Urbana,
                'telefono' => '300 000 0000',
                'eps_id' => Eps::where('codigo', Eps::CODIGO_NO_RECUERDA)->valueOrFail('id'),
            ], new UploadedFile($ruta, 'foto.jpg', 'image/jpeg', test: true));
        } finally {
            @unlink($ruta);
        }
    }

    /**
     * @param  list<string>  $examenes  Códigos de tipos_examen.
     * @param  array<string, mixed>  $datos
     */
    private function orden(Paciente $paciente, array $examenes, array $datos): Orden
    {
        return app(CrearOrden::class)($paciente, $datos + [
            'fecha' => now()->format('Y-m-d'),
            'tipo_evaluacion_id' => TipoEvaluacion::activos()->orderBy('orden')->valueOrFail('id'),
            'examenes' => TipoExamen::whereIn('codigo', $examenes)->pluck('id')->all(),
            'turno_id' => Turno::activos()->orderBy('orden')->valueOrFail('id'),
            'rango_salarial_id' => RangoSalarial::activos()->orderBy('orden')->valueOrFail('id'),
            'fuente_exposicion_id' => FuenteExposicion::activos()->orderBy('orden')->valueOrFail('id'),
        ]);
    }

    private function firmar(Orden $orden, User $registrador): void
    {
        $textos = [];

        foreach (TipoTextoLegal::cases() as $tipo) {
            $textos[$tipo->value] = TextoLegal::vigente($tipo)?->id;
        }

        app(RegistrarConsentimiento::class)($orden, $textos, $this->dibujarFirma(), $registrador);
    }

    private function tipoDocumento(string $codigo): int
    {
        return TipoDocumento::where('codigo', $codigo)->valueOrFail('id');
    }

    private function sexo(string $codigo): int
    {
        return Sexo::where('codigo', $codigo)->valueOrFail('id');
    }

    /** Silueta gris: no se usa la foto de ninguna persona. */
    private function dibujarFoto(string $ruta): void
    {
        $imagen = imagecreatetruecolor(600, 800);
        imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 226, 232, 240));
        $gris = (int) imagecolorallocate($imagen, 148, 163, 184);
        imagefilledellipse($imagen, 300, 300, 240, 280, $gris);
        imagefilledellipse($imagen, 300, 760, 520, 520, $gris);
        imagejpeg($imagen, $ruta, 85);
    }

    private function dibujarFirma(): string
    {
        $imagen = imagecreatetruecolor(600, 200);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, (int) imagecolorallocatealpha($imagen, 255, 255, 255, 127));
        imagesetthickness($imagen, 4);
        $tinta = (int) imagecolorallocate($imagen, 27, 36, 48);
        imageline($imagen, 60, 140, 180, 50, $tinta);
        imageline($imagen, 180, 50, 240, 150, $tinta);
        imageline($imagen, 240, 150, 520, 90, $tinta);

        ob_start();
        imagepng($imagen);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
