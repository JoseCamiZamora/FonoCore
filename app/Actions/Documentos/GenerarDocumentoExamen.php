<?php

namespace App\Actions\Documentos;

use App\Enums\EstadoExamen;
use App\Enums\TipoDocumentoExamen;
use App\Models\DocumentoExamen;
use App\Models\Examen;
use App\Support\Documentos\ContenidoCertificado;
use App\Support\Documentos\ContenidoHistoria;
use App\Support\Documentos\DatosIps;
use App\Support\Documentos\DocumentosDeExamen;
use App\Support\Documentos\FirmaHistoria;
use App\Support\Documentos\ImpresoraPdf;
use App\Support\Examenes\EncabezadoHistoria;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Genera el PDF de la historia o el certificado de un examen cerrado (HC-F5-01; plan §3.8), lo guarda en el disco
 * privado y registra su SHA-256. Si la versión que corresponde ya existe, la devuelve sin generar nada.
 *
 * Con una plantilla en borrador, cortes de prueba o datos de la IPS sin llenar, el PDF sale marcado «Sin validez».
 * En producción no se genera sin los datos de la IPS.
 */
class GenerarDocumentoExamen
{
    /** @return DocumentoExamen|null Null si la plantilla del examen no lleva certificado */
    public function __invoke(Examen $examen, TipoDocumentoExamen $tipo): ?DocumentoExamen
    {
        $disco = Storage::disk((string) config('registro.disco_archivos'));
        $ruta = "documentos/{$examen->id}/".Str::uuid().'.pdf';

        try {
            return DB::transaction(function () use ($examen, $tipo, $disco, $ruta) {
                // Bloqueado: una nota nueva espera, y dos trabajos no generan la misma versión.
                $vigente = Examen::query()->lockForUpdate()->findOrFail($examen->id);

                if ($vigente->estado !== EstadoExamen::Cerrado) {
                    throw new LogicException('Solo se generan documentos de una historia cerrada.');
                }

                $version = DocumentosDeExamen::esperados($vigente)[$tipo->value] ?? null;

                if ($version === null) {
                    return null;
                }

                $existente = $vigente->documentos()->where('tipo', $tipo)->where('version', $version)->first();

                if ($existente !== null) {
                    return $existente;
                }

                $ips = DatosIps::leer();

                if ($ips->faltan !== [] && app()->isProduction()) {
                    throw new RuntimeException('Faltan datos de la IPS para generar documentos: '.implode(', ', $ips->faltan).' (config/ips.php).');
                }

                $documento = [
                    'tipo' => $tipo,
                    'version' => $version,
                    'codigo' => implode('-', str_split(strtoupper(bin2hex(random_bytes(6))), 4)),
                    'ruta' => $ruta,
                    'es_borrador' => ($avisos = $this->avisos($vigente, $ips)) !== [],
                    'generado_en' => now()->toImmutable(),
                ];
                $pdf = $this->imprimir($vigente, $tipo, $ips, $avisos, $documento['codigo'], $version, $documento['generado_en']);

                if (! $disco->put($ruta, $pdf)) {
                    throw new RuntimeException("No se pudo guardar el documento del examen {$vigente->id}.");
                }

                return $vigente->documentos()->create($documento + ['sha256' => hash('sha256', $pdf), 'bytes' => strlen($pdf)]);
            });
        } catch (Throwable $e) {
            $disco->delete($ruta);

            throw $e;
        }
    }

    /** @return list<string> Por qué este documento no tiene validez */
    private function avisos(Examen $examen, DatosIps $ips): array
    {
        return array_values(array_filter([
            $examen->plantilla?->es_borrador ? 'la plantilla no tiene la aprobación de la profesional' : null,
            ($examen->calculos['simulados'] ?? false) ? 'los cálculos usan cortes de prueba' : null,
            $ips->faltan !== [] ? 'faltan datos de la IPS' : null,
        ]));
    }

    /** @param  list<string>  $avisos */
    private function imprimir(Examen $examen, TipoDocumentoExamen $tipo, DatosIps $ips, array $avisos, string $codigo, int $version, CarbonImmutable $cuando): string
    {
        $encabezado = EncabezadoHistoria::de($examen);
        $comunes = ['tipo' => $tipo, 'ips' => $ips, 'avisos' => $avisos, 'firma' => FirmaHistoria::paraPdf($examen)];
        $trabajador = EncabezadoHistoria::dato($encabezado, 'Trabajador', 'Nombre').' · '.EncabezadoHistoria::dato($encabezado, 'Trabajador', 'Documento');
        $pie = [
            "{$tipo->etiqueta()} · Orden {$examen->orden->numero} · {$examen->tipoExamen->nombre}",
            "Código de verificación {$codigo} · Versión {$version}, generada el {$cuando->timezone(config('app.timezone'))->format('d/m/Y \a \l\a\s H:i')}",
        ];

        return match ($tipo) {
            TipoDocumentoExamen::Certificado => ImpresoraPdf::imprimir('pdf.certificado', $comunes + ['certificado' => ContenidoCertificado::de($examen)], $pie, $trabajador),
            TipoDocumentoExamen::Historia => ImpresoraPdf::imprimir('pdf.historia', $comunes + [
                'examen' => $examen,
                'encabezado' => $encabezado,
                'secciones' => ContenidoHistoria::secciones($examen),
                'calculos' => $examen->calculos,
                'notas' => $examen->notas()->with('usuario')->get(),
            ], $pie, $trabajador),
        };
    }
}
