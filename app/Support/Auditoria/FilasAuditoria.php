<?php

namespace App\Support\Auditoria;

use App\Models\Examen;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Las filas de FiltroAuditoria listas para la pantalla y el Excel: quién, qué hizo, en qué, desde qué equipo y el
 * antes y después de cada campo, con lo reservado oculto (PresentacionAuditoria).
 *
 * @phpstan-type Fila array{clave: string, fecha: CarbonImmutable, quien: string, accion: string, en_que: string, referencia: string, equipo: string, ip: string, campos: list<array{campo: string, antes: string, despues: string, reservado: bool}>}
 */
final class FilasAuditoria
{
    /**
     * @param  iterable<object>  $filas  Filas de FiltroAuditoria::consulta()
     * @return list<Fila>
     */
    public static function de(iterable $filas): array
    {
        $filas = collect($filas);
        $tabla = (string) config('audit.drivers.database.table', 'auditoria');

        $cambios = DB::table($tabla)->whereIn('id', $filas->where('fuente', 'cambio')->pluck('id'))
            ->get(['id', 'old_values', 'new_values', 'ip_address', 'user_agent'])->keyBy('id');
        $descargas = DB::table('descargas_certificado')->join('documentos_examen', 'documentos_examen.id', '=', 'descargas_certificado.documento_id')
            ->whereIn('descargas_certificado.id', $filas->where('fuente', 'descarga')->pluck('id'))
            ->get(['descargas_certificado.id', 'documentos_examen.version'])->keyBy('id');
        $usuarios = DB::table('users')->whereIn('id', $filas->pluck('usuario_id')->filter())->pluck('name', 'id');
        $referencias = PresentacionAuditoria::referencias($filas->map(fn ($f) => ['tipo' => (string) $f->tipo, 'id' => (int) $f->registro])->values()->all());

        // Lo que ya no existe (un diagnóstico borrado) se ubica por el examen que guardó el registro.
        $huerfanos = $filas->filter(fn ($f) => ! isset($referencias[$f->tipo.'#'.$f->registro]) && isset($cambios[$f->id]))
            ->mapWithKeys(fn ($f) => [$f->tipo.'#'.$f->registro => (self::json($cambios[$f->id]->old_values) + self::json($cambios[$f->id]->new_values))['examen_id'] ?? null])
            ->filter(fn ($id) => is_int($id));
        $deExamenes = PresentacionAuditoria::referencias($huerfanos->map(fn (int $id) => ['tipo' => Examen::class, 'id' => $id])->values()->all());
        foreach ($huerfanos as $clave => $examenId) {
            $referencias[$clave] = $deExamenes[Examen::class.'#'.$examenId] ?? '';
        }

        return $filas->map(function (object $f) use ($cambios, $descargas, $usuarios, $referencias) {
            $esDescarga = $f->fuente === 'descarga';
            $registro = $esDescarga ? null : $cambios[$f->id] ?? null;
            $antes = self::json($registro?->old_values);
            $despues = self::json($registro?->new_values);

            return [
                'clave' => "{$f->fuente}-{$f->id}",
                'fecha' => CarbonImmutable::parse($f->fecha)->timezone(config('app.timezone')),
                'quien' => $f->usuario_id === null ? 'Sistema' : (string) ($usuarios[$f->usuario_id] ?? 'Usuario '.$f->usuario_id),
                'accion' => PresentacionAuditoria::accion((string) $f->evento, $despues),
                'en_que' => $esDescarga ? 'Certificado de la empresa' : PresentacionAuditoria::tipo((string) $f->tipo)[0],
                'referencia' => $referencias[$f->tipo.'#'.$f->registro] ?? '',
                'equipo' => PresentacionAuditoria::equipo($registro?->user_agent),
                'ip' => (string) $registro?->ip_address,
                'campos' => $esDescarga
                    ? [['campo' => 'Versión descargada', 'antes' => '—', 'despues' => (string) ($descargas[$f->id]->version ?? '—'), 'reservado' => false]]
                    : PresentacionAuditoria::campos((string) $f->tipo, $antes, $despues),
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    private static function json(mixed $valor): array
    {
        $datos = is_string($valor) ? json_decode($valor, true) : $valor;

        return is_array($datos) ? $datos : [];
    }
}
