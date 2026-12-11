<?php

namespace App\Actions\Consentimientos;

use App\Enums\Firmante;
use App\Enums\TipoTextoLegal;
use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\TextoLegal;
use App\Models\User;
use App\Support\Consentimientos\FirmaDibujada;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registra la firma del consentimiento informado y de la autorización de datos de una orden (HC-F1-06).
 *
 * - Se aceptan los dos documentos, cada uno en la versión vigente que se mostró en pantalla. Si mientras tanto
 *   se publicó otra versión, no se registra: hay que mostrar el texto nuevo.
 * - Una sola firma para los dos: PNG con trazo, en el disco privado, con su SHA-256.
 * - Firma el paciente o, si la orden requiere acompañante, el acompañante (sus datos salen de la orden).
 * - Un texto en borrador solo se firma fuera de producción (config consentimientos.permitir_borrador).
 * - Una orden se firma una sola vez; lo firmado no cambia.
 */
class RegistrarConsentimiento
{
    /**
     * @param  array<string, int|string|null>  $textosAceptados  Tipo de documento => id del texto mostrado y aceptado.
     * @return Collection<int, Consentimiento>
     *
     * @throws ValidationException
     */
    public function __invoke(Orden $orden, array $textosAceptados, mixed $firma, User $registrador): Collection
    {
        if ($orden->consentimientos()->exists()) {
            throw ValidationException::withMessages(['orden' => 'Esta orden ya tiene el consentimiento firmado.']);
        }

        $textos = $this->textosAceptados($textosAceptados);
        $bytes = FirmaDibujada::bytes($firma);

        if ($bytes === null) {
            throw ValidationException::withMessages(['firma' => 'Falta la firma: pida que firme en el recuadro.']);
        }

        [$firmante, $nombre, $documento] = $this->firmante($orden);

        $disco = Storage::disk((string) config('registro.disco_archivos'));
        $ruta = config('consentimientos.carpeta_firmas').'/'.Str::uuid().'.png';
        $disco->put($ruta, $bytes);

        try {
            return DB::transaction(function () use ($orden, $textos, $firmante, $nombre, $documento, $ruta, $bytes, $registrador) {
                Orden::query()->whereKey($orden->id)->lockForUpdate()->first();

                $firmadoEn = now();
                $consentimientos = new Collection;

                foreach ($textos as $texto) {
                    $consentimientos->push($orden->consentimientos()->create([
                        'tipo' => $texto->tipo,
                        'texto_legal_id' => $texto->id,
                        'firmante' => $firmante,
                        'firmante_nombre' => $nombre,
                        'firmante_documento' => $documento,
                        'firma_ruta' => $ruta,
                        'firma_sha256' => hash('sha256', $bytes),
                        'firmado_en' => $firmadoEn,
                        'registrado_por' => $registrador->id,
                    ]));
                }

                return $consentimientos;
            });
        } catch (Throwable $e) {
            $disco->delete($ruta);

            if ($e instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['orden' => 'Esta orden ya tiene el consentimiento firmado.']);
            }

            throw $e;
        }
    }

    /**
     * La versión vigente de cada documento, que debe ser la que se aceptó.
     *
     * @param  array<string, int|string|null>  $textosAceptados
     * @return list<TextoLegal>
     *
     * @throws ValidationException
     */
    private function textosAceptados(array $textosAceptados): array
    {
        $textos = [];
        $errores = [];

        foreach (TipoTextoLegal::cases() as $tipo) {
            $vigente = TextoLegal::vigente($tipo);
            $aceptado = $textosAceptados[$tipo->value] ?? null;

            if ($vigente === null) {
                $errores["aceptados.{$tipo->value}"] = "No hay un texto publicado de {$tipo->etiqueta()}. Avise al administrador.";
            } elseif ($aceptado === null || $aceptado === '') {
                $errores["aceptados.{$tipo->value}"] = "Falta aceptar: {$tipo->etiqueta()}.";
            } elseif ((int) $aceptado !== $vigente->id) {
                $errores["aceptados.{$tipo->value}"] = "Se publicó una versión nueva de {$tipo->etiqueta()}. Recargue la página y muéstrela de nuevo.";
            } elseif ($vigente->es_borrador && ! config('consentimientos.permitir_borrador')) {
                $errores["aceptados.{$tipo->value}"] = "{$tipo->etiqueta()} es un texto de prueba sin aprobación legal y no se puede firmar.";
            } else {
                $textos[] = $vigente;
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return $textos;
    }

    /**
     * @return array{Firmante, string, string}
     */
    private function firmante(Orden $orden): array
    {
        if ($orden->requiere_acompanante) {
            return [Firmante::Acompanante, (string) $orden->acompanante_nombre, (string) $orden->acompanante_documento];
        }

        return [Firmante::Paciente, $orden->paciente->nombre_completo, $orden->paciente->numero_documento];
    }
}
