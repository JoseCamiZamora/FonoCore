<?php

namespace Database\Seeders;

use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\Catalogo;
use App\Models\Catalogos\CatalogoOficial;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\EstadoCivil;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\IdentidadGenero;
use App\Models\Catalogos\NivelEducativo;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\Recomendacion;
use App\Models\Catalogos\Remision;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\TipoExamen;
use App\Models\Catalogos\Turno;
use Illuminate\Database\Seeder;

/**
 * Catálogos propios de la operación, seguros en producción.
 * Usa firstOrCreate: crea lo que falta y nunca sobrescribe lo que el Super admin haya editado.
 *
 * Las listas del registro (identidad de género, estado civil, nivel educativo) son una propuesta que
 * la profesional valida en HC-F1-08; el Super admin las ajusta desde /admin sin tocar código.
 */
class CatalogosBaseSeeder extends Seeder
{
    /** Tipos de evaluación observados en SIMEON (docs/analisis-referencia-simeon.md). */
    private const TIPOS_EVALUACION = [
        'pre_ingreso' => 'Pre-ingreso',
        'periodico' => 'Periódico',
        'cambio_ocupacion' => 'Cambio de ocupación',
        'egreso' => 'Egreso',
        'post_incapacidad' => 'Post-incapacidad',
        'retorno_laboral' => 'Retorno laboral',
        'seguimiento' => 'Seguimiento',
    ];

    /**
     * Énfasis del piloto, que solo es de fonoaudiología: Tamiz (auditivo) y Voz (fonatorio).
     * De los 19 de SIMEON no se cargan los de otras especialidades (decisión del 10 de diciembre de 2026);
     * si se necesita otro, el Super admin lo agrega desde /admin.
     */
    private const ENFASIS = [
        'sistema_auditivo' => 'Sistema Auditivo',
        'sistema_fonatorio' => 'Sistema Fonatorio',
    ];

    private const IDENTIDADES_GENERO = [
        'masculino' => 'Masculino',
        'femenino' => 'Femenino',
        'transgenero' => 'Transgénero',
        'no_binario' => 'No binario',
        'otra' => 'Otra',
        'prefiere_no_decir' => 'Prefiere no decir',
    ];

    private const ESTADOS_CIVILES = [
        'soltero' => 'Soltero(a)',
        'casado' => 'Casado(a)',
        'union_libre' => 'Unión libre',
        'separado' => 'Separado(a) o divorciado(a)',
        'viudo' => 'Viudo(a)',
    ];

    private const NIVELES_EDUCATIVOS = [
        'ninguno' => 'Ninguno',
        'preescolar' => 'Preescolar',
        'basica_primaria' => 'Básica primaria',
        'basica_secundaria' => 'Básica secundaria',
        'media' => 'Media',
        'tecnico' => 'Técnico',
        'tecnologo' => 'Tecnólogo',
        'universitario' => 'Universitario',
        'especializacion' => 'Especialización',
        'maestria' => 'Maestría',
        'doctorado' => 'Doctorado',
    ];

    /**
     * Información laboral de la orden (HC-F1-05). SIMEON pide turno, rango salarial y fuente de la exposición,
     * pero el análisis no trae sus valores: estos son los iniciales aprobados el 11 de diciembre de 2026,
     * que la profesional valida en HC-F1-08. Rangos en salarios mínimos mensuales legales vigentes (SMMLV).
     */
    private const TURNOS = [
        'diurno' => 'Diurno',
        'nocturno' => 'Nocturno',
        'rotativo' => 'Rotativo',
        'mixto' => 'Mixto',
    ];

    private const RANGOS_SALARIALES = [
        'menos_1' => 'Menos de 1 SMMLV',
        '1_a_2' => '1 a 2 SMMLV',
        '2_a_4' => '2 a 4 SMMLV',
        '4_a_6' => '4 a 6 SMMLV',
        'mas_6' => 'Más de 6 SMMLV',
    ];

    /** Fuente de la exposición a riesgo, como en SIMEON (docs/analisis-referencia-simeon.md). */
    private const FUENTES_EXPOSICION = [
        'desconoce' => 'Desconoce',
        'empresa' => 'Empresa',
        'trabajador' => 'Trabajador',
    ];

    /** Exámenes del piloto (docs/analisis-referencia-simeon.md). */
    private const TIPOS_EXAMEN = [
        'tamiz' => 'Audiometría Ocupacional Tamiz',
        'voz' => 'Evaluación Ocupacional de la Voz',
    ];

    /**
     * Recomendaciones iniciales de Tamiz (HC-F3-04): las de la historia de SIMEON, tal como quedaron en la maqueta
     * aprobada. La profesional las valida y el Super admin las ajusta en /admin/catalogos.
     */
    private const RECOMENDACIONES_TAMIZ = [
        'tamiz_proteccion_80db' => 'Usar protección auditiva si se expone a más de 80 dB',
        'tamiz_sin_insercion' => 'No usar protección de inserción hasta manejar los hallazgos del conducto auditivo',
        'tamiz_capacitacion' => 'Capacitación en cuidado auditivo',
        'tamiz_sve' => 'Incluir en el sistema de vigilancia epidemiológica (SVE)',
        'tamiz_control_programa' => 'Control según el programa',
        'tamiz_glicerina' => 'Glicerina carbonatada',
        'tamiz_lavado_oido' => 'Lavado de oído por especialista',
        'tamiz_examenes_complementarios' => 'Exámenes complementarios',
        'tamiz_otorrino' => 'Remisión a otorrinolaringología',
        'tamiz_medico_laboral_85db' => 'Valoración por médico laboral si se expone a más de 85 dB',
        'tamiz_confirmacion_30_dias' => 'Audiometría de confirmación en 30 días',
        'tamiz_comparar_base' => 'Comparar con la audiometría base',
        'tamiz_tonal_aerea_osea' => 'Audiometría tonal (aérea y ósea)',
    ];

    /** Las que dejarían ver un hallazgo clínico no salen en el certificado de la empresa (HC-F5-01). */
    private const FUERA_DEL_CERTIFICADO = ['tamiz_sin_insercion', 'tamiz_glicerina', 'tamiz_lavado_oido'];

    /** Recomendaciones y remisiones iniciales de Voz (HC-F4-01): las de SIMEON, por validar con la profesional. */
    private const RECOMENDACIONES_VOZ = [
        'voz_higiene' => 'Higiene vocal',
        'voz_pausas' => 'Pausas con ejercicios de respiración',
        'voz_hidratacion' => 'Hidratación, al menos 1 litro de agua al día',
        'voz_reposo' => 'Reposo vocal fuera del trabajo',
        'voz_sve' => 'Incluir en el sistema de vigilancia epidemiológica (SVE) de voz',
        'voz_temperatura' => 'Evitar aire acondicionado, calefacción y cambios bruscos de temperatura',
        'voz_bebidas' => 'Evitar bebidas muy frías o muy calientes',
        'voz_examenes_complementarios' => 'Exámenes complementarios',
    ];

    private const REMISIONES_VOZ = [
        'voz_foniatria' => 'Foniatría',
        'voz_fonoaudiologia' => 'Fonoaudiología',
        'voz_medicina_general' => 'Medicina general',
        'voz_medicina_laboral' => 'Medicina laboral',
        'voz_otorrino' => 'Otorrinolaringología',
        'voz_psicologia' => 'Psicología',
        'voz_terapia_ocupacional' => 'Terapia ocupacional',
        'voz_otra' => 'Otra',
    ];

    public function run(): void
    {
        $this->sembrar(TipoEvaluacion::class, self::TIPOS_EVALUACION);
        $this->sembrar(Enfasis::class, self::ENFASIS);
        $this->sembrar(IdentidadGenero::class, self::IDENTIDADES_GENERO);
        $this->sembrar(EstadoCivil::class, self::ESTADOS_CIVILES);
        $this->sembrar(NivelEducativo::class, self::NIVELES_EDUCATIVOS);
        $this->sembrar(TipoExamen::class, self::TIPOS_EXAMEN, ['especialidad' => 'Fonoaudiología']);
        $this->sembrar(Turno::class, self::TURNOS);
        $this->sembrar(RangoSalarial::class, self::RANGOS_SALARIALES);
        $this->sembrar(FuenteExposicion::class, self::FUENTES_EXPOSICION);

        foreach ([Eps::class, Arl::class, Afp::class] as $modelo) {
            $this->sembrarOpcionesDelSistema($modelo);
        }

        if (($tamiz = TipoExamen::where('codigo', 'tamiz')->first()) !== null) {
            $this->sembrar(Recomendacion::class, self::RECOMENDACIONES_TAMIZ, ['tipo_examen_id' => $tamiz->id], array_fill_keys(self::FUERA_DEL_CERTIFICADO, ['en_certificado' => false]));
        }

        if (($voz = TipoExamen::where('codigo', 'voz')->first()) !== null) {
            $this->sembrar(Recomendacion::class, self::RECOMENDACIONES_VOZ, ['tipo_examen_id' => $voz->id]);
            $this->sembrar(Remision::class, self::REMISIONES_VOZ, ['tipo_examen_id' => $voz->id], ['voz_otra' => ['pide_destino' => true]]);
        }
    }

    /**
     * @param  class-string<Catalogo>  $modelo
     * @param  array<string, string>  $items
     * @param  array<string, string|int>  $extras  Columnas adicionales de cada registro nuevo.
     * @param  array<string, array<string, bool>>  $propios  Columnas que solo llevan algunos: código => columnas.
     */
    private function sembrar(string $modelo, array $items, array $extras = [], array $propios = []): void
    {
        $orden = 0;
        foreach ($items as $codigo => $nombre) {
            $modelo::firstOrCreate(['codigo' => $codigo], ['nombre' => $nombre, 'orden' => $orden += 10] + $extras + ($propios[$codigo] ?? []));
        }
    }

    /**
     * Opciones del sistema de EPS, ARL y AFP, que no vienen en la fuente oficial: "No recuerda" (10 de diciembre de
     * 2026), para no bloquear la admisión, y "Magisterio" y "Régimen de excepción" (17 de diciembre de 2026), para los
     * trabajadores que no se afilian al sistema general, como los docentes.
     *
     * @param  class-string<CatalogoOficial>  $modelo
     */
    private function sembrarOpcionesDelSistema(string $modelo): void
    {
        foreach ($modelo::opcionesDelSistema() as $codigo => $nombre) {
            $opcion = $modelo::firstOrNew(['codigo' => $codigo]);

            if (! $opcion->exists) {
                $opcion->forceFill([
                    'nombre' => $nombre,
                    'es_del_sistema' => true,
                    'fuente' => 'FonoCore (opción del sistema)',
                    'version_fuente' => 'n/a',
                ])->save();

                continue;
            }

            // La fila existe pero perdió la marca (p. ej. tras revertir y repetir la migración) y una importación
            // pudo desactivarla: se restaura. Si ya tiene la marca, se respeta lo que haya editado el Super admin.
            if (! $opcion->getAttribute('es_del_sistema')) {
                $opcion->forceFill(['es_del_sistema' => true, 'activo' => true])->save();
            }
        }
    }
}
