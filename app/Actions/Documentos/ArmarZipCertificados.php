<?php

namespace App\Actions\Documentos;

use App\Models\DocumentoExamen;
use App\Models\User;
use App\Support\Documentos\EntregaDocumento;
use App\Support\Documentos\FiltroCertificados;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use ZipArchive;

/**
 * Reúne en un ZIP los certificados de una empresa y deja registrada la descarga de cada uno (HC-F5-04). No autoriza:
 * eso lo hace el controlador.
 *
 * Un archivo perdido o alterado no detiene a los demás: no se incluye ni cuenta como descargado, y el ZIP lo dice.
 */
class ArmarZipCertificados
{
    public const NO_INCLUIDOS = 'certificados-no-incluidos.txt';

    public function __construct(private RegistrarDescargaCertificado $registrar) {}

    /** @return string|null Ruta del ZIP temporal, que quien lo entrega debe borrar; null si no hay certificados. */
    public function __invoke(FiltroCertificados $filtro, User $usuario): ?string
    {
        $documentos = $filtro->consulta((int) $usuario->empresa_id)
            ->with(['examen.orden', 'examen.tipoExamen'])
            ->orderBy('documentos_examen.id')
            ->limit((int) config('portal.certificados_por_descarga'))
            ->get();

        if ($documentos->isEmpty()) {
            return null;
        }

        $ruta = tempnam(sys_get_temp_dir(), 'certificados');
        $zip = new ZipArchive;

        if ($ruta === false || $zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP de certificados.');
        }

        [$incluidos, $faltan] = $documentos->partition(function (DocumentoExamen $documento) use ($zip) {
            try {
                return $zip->addFromString($documento->nombreArchivo(), EntregaDocumento::leer($documento));
            } catch (HttpExceptionInterface) {
                return false;
            }
        });

        if ($faltan->isNotEmpty()) {
            $zip->addFromString(self::NO_INCLUIDOS, "Estos certificados no se pudieron incluir. Avise al administrador.\r\n\r\n"
                .$faltan->map(fn (DocumentoExamen $d) => "Orden {$d->examen->orden->numero}, {$d->examen->tipoExamen->nombre}")->implode("\r\n")."\r\n");
        }

        if (! $zip->close()) {
            @unlink($ruta);

            throw new RuntimeException('No se pudo guardar el archivo ZIP de certificados.');
        }

        DB::transaction(fn () => $incluidos->each(fn (DocumentoExamen $documento) => ($this->registrar)($documento, $usuario)));

        return $ruta;
    }
}
