<?php

namespace App\Support\Auditoria;

use App\Models\AudiometriaBase;
use App\Models\Catalogos\Catalogo;
use App\Models\Cita;
use App\Models\Consentimiento;
use App\Models\Diagnostico;
use App\Models\Disponibilidad;
use App\Models\DocumentoExamen;
use App\Models\Empresa;
use App\Models\Equipo;
use App\Models\EquivalenciaCie;
use App\Models\Examen;
use App\Models\FraseGuardada;
use App\Models\NotaAclaratoria;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use App\Models\RecomendacionExamen;
use App\Models\RemisionExamen;
use App\Models\RespuestaVhi10;
use App\Models\SugerenciaClinica;
use App\Models\TextoLegal;
use App\Models\UmbralAudiometria;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cómo se lee la auditoría en la pantalla y el Excel del Super admin (decisiones del 17 de diciembre de 2026).
 *
 * El Super admin no ve contenido clínico ni datos personales del paciente: de esos campos queda que cambiaron, quién y
 * cuándo, pero no el valor. Los modelos ya guardan ocultos los datos clínicos (DatoReservado); aquí se ocultan además
 * los personales y los que se guardaron antes de ocultarlos (los nombres de las recomendaciones, hasta HC-F5-06). La
 * tabla no se modifica: es de solo inserción.
 */
final class PresentacionAuditoria
{
    public const RESERVADO = 'Reservado';

    /** Las historias y lo que depende de ellas: el registro dice de qué orden son. */
    private const DE_EXAMEN = [
        Diagnostico::class, UmbralAudiometria::class, RecomendacionExamen::class, RemisionExamen::class, RespuestaVhi10::class,
        SugerenciaClinica::class, NotaAclaratoria::class, DocumentoExamen::class, AudiometriaBase::class,
    ];

    /** Grupos del filtro «En qué». */
    public const GRUPOS = [
        'historias' => 'Historias clínicas',
        'pacientes' => 'Pacientes y firmas',
        'ordenes' => 'Órdenes y agenda',
        'documentos' => 'Documentos y descargas',
        'configuracion' => 'Usuarios y configuración',
    ];

    /** Campos que se muestran con su valor; el resto de un tipo con '*' sale reservado. */
    private const VISIBLES = [
        Paciente::class => ['registro_completo', 'es_independiente', 'empresa_id'],
        Consentimiento::class => ['orden_id', 'paciente_id', 'tipo', 'texto_legal_id', 'firmante', 'firmado_en', 'registrado_por', 'origen_id'],
    ];

    /** Campos reservados de tipos que en general se muestran. */
    private const RESERVADOS = [
        Orden::class => ['acompanante_nombre', 'acompanante_documento', 'acompanante_parentesco', 'acompanante_telefono', 'responsable_nombre', 'responsable_documento', 'responsable_parentesco', 'responsable_telefono'],
        RecomendacionExamen::class => ['recomendacion_id', 'nombre'],
        Profesional::class => ['firma_ruta', 'firma_sha256'],
    ];

    /** @return array{0: string, 1: string} Nombre del tipo y su grupo */
    public static function tipo(string $clase): array
    {
        return match (true) {
            $clase === Examen::class => ['Examen', 'historias'],
            $clase === Diagnostico::class => ['Diagnóstico', 'historias'],
            $clase === UmbralAudiometria::class => ['Umbral de audiometría', 'historias'],
            $clase === RecomendacionExamen::class => ['Recomendación de la historia', 'historias'],
            $clase === RemisionExamen::class => ['Remisión', 'historias'],
            $clase === RespuestaVhi10::class => ['Respuesta del VHI-10', 'historias'],
            $clase === SugerenciaClinica::class => ['Sugerencia del sistema', 'historias'],
            $clase === NotaAclaratoria::class => ['Nota aclaratoria', 'historias'],
            $clase === AudiometriaBase::class => ['Audiometría base', 'historias'],
            $clase === FraseGuardada::class => ['Frase guardada', 'historias'],
            $clase === Paciente::class => ['Paciente', 'pacientes'],
            $clase === Consentimiento::class => ['Firma del consentimiento', 'pacientes'],
            $clase === Orden::class => ['Orden', 'ordenes'],
            $clase === Cita::class => ['Cita', 'ordenes'],
            $clase === Disponibilidad::class => ['Disponibilidad', 'ordenes'],
            $clase === DocumentoExamen::class => ['Documento', 'documentos'],
            $clase === User::class => ['Usuario', 'configuracion'],
            $clase === Profesional::class => ['Profesional', 'configuracion'],
            $clase === Empresa::class => ['Empresa', 'configuracion'],
            $clase === Equipo::class => ['Audiómetro', 'configuracion'],
            $clase === EquivalenciaCie::class => ['Equivalencia CIE', 'configuracion'],
            $clase === PlantillaExamen::class => ['Plantilla', 'configuracion'],
            $clase === TextoLegal::class => ['Texto legal', 'configuracion'],
            is_subclass_of($clase, Catalogo::class) => ['Catálogo: '.class_basename($clase), 'configuracion'],
            default => [class_basename($clase), 'configuracion'],
        };
    }

    /** @return list<class-string> Los tipos de un grupo del filtro (los catálogos van aparte, por su clase base). */
    public static function clasesDe(string $grupo): array
    {
        $todas = [Examen::class, ...self::DE_EXAMEN, FraseGuardada::class, Paciente::class, Consentimiento::class, Orden::class, Cita::class, Disponibilidad::class,
            User::class, Profesional::class, Empresa::class, Equipo::class, EquivalenciaCie::class, PlantillaExamen::class, TextoLegal::class];

        return array_values(array_filter($todas, fn (string $c) => self::tipo($c)[1] === $grupo));
    }

    /**
     * Qué hizo, en palabras. Algunos cambios tienen nombre propio (cerró una historia, desactivó un usuario).
     *
     * @param  array<string, mixed>  $nuevos
     */
    public static function accion(string $evento, array $nuevos): string
    {
        return match (true) {
            $evento === 'descargo' => 'Descargó',
            $evento === 'created' => 'Creó',
            $evento === 'deleted' => 'Borró',
            $evento === 'restored' => 'Restauró',
            $evento === 'rol_asignado' => 'Asignó rol',
            $evento === User::EVENTO_CONTRASENA => 'Cambió contraseña',
            str_starts_with($evento, 'rol_') => 'Quitó rol',
            ($nuevos['estado'] ?? null) === 'cerrado' => 'Cerró',
            ($nuevos['estado'] ?? null) === 'cancelado', ($nuevos['estado'] ?? null) === 'cancelada' => 'Canceló',
            ($nuevos['activo'] ?? null) === false => 'Desactivó',
            ($nuevos['activo'] ?? null) === true => 'Reactivó',
            default => 'Cambió',
        };
    }

    /**
     * Cada campo con su valor antes y después, ya ocultos los reservados.
     *
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $despues
     * @return list<array{campo: string, antes: string, despues: string, reservado: bool}>
     */
    public static function campos(string $clase, array $antes, array $despues): array
    {
        $filas = [];

        foreach (array_unique([...array_keys($antes), ...array_keys($despues)]) as $campo) {
            if (in_array($campo, ['id', 'created_at', 'updated_at'], true)) {
                continue;
            }

            $reservado = self::reservado($clase, (string) $campo)
                || ($antes[$campo] ?? null) === DatoReservado::TEXTO || ($despues[$campo] ?? null) === DatoReservado::TEXTO;

            $filas[] = [
                'campo' => self::etiquetaCampo((string) $campo),
                'antes' => $reservado ? self::RESERVADO : self::texto((string) $campo, $antes[$campo] ?? null),
                'despues' => $reservado ? self::RESERVADO : self::texto((string) $campo, $despues[$campo] ?? null),
                'reservado' => $reservado,
            ];
        }

        return $filas;
    }

    public static function reservado(string $clase, string $campo): bool
    {
        if (isset(self::VISIBLES[$clase])) {
            return ! in_array($campo, self::VISIBLES[$clase], true);
        }

        return in_array($campo, self::RESERVADOS[$clase] ?? [], true);
    }

    /**
     * De qué registro se trata, sin datos personales: la orden de una historia, de una cita o de una firma; el documento
     * de un paciente con solo sus últimos cuatro dígitos; el nombre de un usuario, una empresa o un audiómetro.
     *
     * @param  list<array{tipo: string, id: int}>  $registros
     * @return array<string, string> "clase#id" => referencia
     */
    public static function referencias(array $registros): array
    {
        $ids = [];
        foreach ($registros as $r) {
            $ids[$r['tipo']][] = $r['id'];
        }

        $refs = [];
        $orden = fn (?int $consecutivo) => $consecutivo === null ? '' : 'Orden '.str_pad((string) $consecutivo, 6, '0', STR_PAD_LEFT);

        // Historias y lo que depende de ellas: el tipo de examen y la orden.
        $examenes = [];
        foreach ([Examen::class, ...self::DE_EXAMEN] as $clase) {
            if (! isset($ids[$clase])) {
                continue;
            }

            $tabla = (new $clase)->getTable();
            $deExamen = $clase === Examen::class
                ? array_combine($ids[$clase], $ids[$clase])
                : DB::table($tabla)->whereIn('id', $ids[$clase])->pluck('examen_id', 'id')->all();

            foreach ($deExamen as $id => $examenId) {
                $examenes[$clase.'#'.$id] = $examenId;
            }
        }

        if ($examenes !== []) {
            $datos = DB::table('examenes')->join('ordenes', 'ordenes.id', '=', 'examenes.orden_id')->join('tipos_examen', 'tipos_examen.id', '=', 'examenes.tipo_examen_id')
                ->whereIn('examenes.id', array_values($examenes))->get(['examenes.id', 'ordenes.consecutivo', 'tipos_examen.nombre'])->keyBy('id');

            foreach ($examenes as $clave => $examenId) {
                $d = $datos[$examenId] ?? null;
                $refs[$clave] = $d === null ? '' : "{$d->nombre} · {$orden($d->consecutivo)}";
            }
        }

        foreach ([Orden::class => 'id', Cita::class => 'orden_id', Consentimiento::class => 'orden_id'] as $clase => $columna) {
            if (isset($ids[$clase])) {
                $tabla = (new $clase)->getTable();
                $filas = DB::table("{$tabla} as r")->leftJoin('ordenes as o', 'o.id', '=', "r.{$columna}")->whereIn('r.id', $ids[$clase])->pluck('o.consecutivo', 'r.id');
                foreach ($ids[$clase] as $id) {
                    $refs[$clase.'#'.$id] = $orden($filas[$id] ?? null) ?: ($clase === Consentimiento::class ? 'Firma del paciente' : '');
                }
            }
        }

        if (isset($ids[Paciente::class])) {
            foreach (DB::table('pacientes')->whereIn('id', $ids[Paciente::class])->pluck('numero_documento', 'id') as $id => $documento) {
                $refs[Paciente::class.'#'.$id] = 'Documento terminado en '.substr((string) $documento, -4);
            }
        }

        $nombres = [User::class => ['users', 'name'], Empresa::class => ['empresas', 'razon_social'], Equipo::class => ['equipos', 'nombre']];
        foreach ($nombres as $clase => [$tabla, $columna]) {
            if (isset($ids[$clase])) {
                foreach (DB::table($tabla)->whereIn('id', $ids[$clase])->pluck($columna, 'id') as $id => $nombre) {
                    $refs[$clase.'#'.$id] = (string) $nombre;
                }
            }
        }

        if (isset($ids[Profesional::class])) {
            foreach (DB::table('profesionales')->join('users', 'users.id', '=', 'profesionales.usuario_id')->whereIn('profesionales.id', $ids[Profesional::class])->pluck('users.name', 'profesionales.id') as $id => $nombre) {
                $refs[Profesional::class.'#'.$id] = (string) $nombre;
            }
        }

        return $refs;
    }

    /** "Chrome en Windows", a partir del navegador que dejó el registro. */
    public static function equipo(?string $agente): string
    {
        if ($agente === null || $agente === '') {
            return '';
        }

        $navegador = match (true) {
            str_contains($agente, 'Edg/') => 'Edge',
            str_contains($agente, 'OPR/') => 'Opera',
            str_contains($agente, 'Firefox/') => 'Firefox',
            str_contains($agente, 'Chrome/') => 'Chrome',
            str_contains($agente, 'Safari/') => 'Safari',
            default => '',
        };

        if ($navegador === '') {
            return ''; // No fue un navegador: una tarea programada o la consola.
        }

        $sistema = match (true) {
            str_contains($agente, 'Android') => 'Android',
            str_contains($agente, 'iPhone'), str_contains($agente, 'iPad') => 'iPhone o iPad',
            str_contains($agente, 'Windows') => 'Windows',
            str_contains($agente, 'Mac OS') => 'Mac',
            str_contains($agente, 'Linux') => 'Linux',
            default => '',
        };

        return $sistema === '' ? $navegador : "{$navegador} en {$sistema}";
    }

    private static function nombre(string $campo, int $id): string
    {
        $origen = self::NOMBRES[$campo];
        $nombre = count($origen) === 4
            ? DB::table($origen[0])->join($origen[2], "{$origen[2]}.id", '=', $origen[3])->where("{$origen[0]}.id", $id)->value($origen[1])
            : DB::table($origen[0])->where('id', $id)->value($origen[1]);

        return match (true) {
            $nombre === null => (string) $id,
            $campo === 'plantilla_id' => "Versión {$nombre}",
            default => (string) $nombre,
        };
    }

    private static function etiquetaCampo(string $campo): string
    {
        $base = (string) preg_replace('/_id\z/', '', $campo);

        return ucfirst(str_replace('_', ' ', $base));
    }

    /** Los nombres de lo que el registro guarda por número, para no mostrar «Profesional 1». */
    private const NOMBRES = [
        'profesional_id' => ['profesionales', 'users.name', 'users', 'profesionales.usuario_id'],
        'usuario_id' => ['users', 'name'], 'registrado_por' => ['users', 'name'],
        'empresa_id' => ['empresas', 'razon_social'], 'empresa_convenio_id' => ['empresas', 'razon_social'], 'empresa_usuaria_id' => ['empresas', 'razon_social'],
        'equipo_id' => ['equipos', 'nombre'], 'tipo_examen_id' => ['tipos_examen', 'nombre'], 'tipo_evaluacion_id' => ['tipos_evaluacion', 'nombre'],
        'plantilla_id' => ['plantillas_examen', 'version'], 'turno_id' => ['turnos', 'nombre'], 'rango_salarial_id' => ['rangos_salariales', 'nombre'],
        'fuente_exposicion_id' => ['fuentes_exposicion', 'nombre'], 'enfasis_id' => ['enfasis', 'nombre'],
    ];

    /** @var array<string, string> */
    private static array $nombres = [];

    private static function texto(string $campo, mixed $valor): string
    {
        if (is_int($valor) && isset(self::NOMBRES[$campo])) {
            return self::$nombres["{$campo}#{$valor}"] ??= self::nombre($campo, $valor);
        }

        if (is_string($valor) && preg_match('/\A\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $valor) === 1) {
            return CarbonImmutable::parse($valor)->timezone(config('app.timezone'))->format('d/m/Y H:i');
        }

        if (in_array($campo, ['estado', 'modo', 'tipo', 'firmante', 'origen'], true) && is_string($valor) && preg_match('/\A[a-z_]+\z/', $valor) === 1) {
            return ucfirst(str_replace('_', ' ', $valor));
        }

        return match (true) {
            $valor === null, $valor === '' => '—',
            $valor === true => 'Sí',
            $valor === false => 'No',
            is_array($valor) => implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE), $valor)),
            default => (string) $valor,
        };
    }
}
