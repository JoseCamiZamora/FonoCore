<?php

namespace App\Actions\Consentimientos;

use App\Enums\Firmante;
use App\Enums\TipoTextoLegal;
use App\Models\Consentimiento;
use App\Models\Orden;
use App\Models\Paciente;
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
 * Registra la firma del consentimiento informado y de la autorización de datos (HC-F1-06), del paciente o de una orden.
 *
 * - Se aceptan los dos documentos, cada uno en la versión vigente que se mostró en pantalla. Si mientras tanto
 *   se publicó otra versión, no se registra: hay que mostrar el texto nuevo.
 * - Una sola firma para los dos: PNG con trazo, en el disco privado, con su SHA-256.
 * - El paciente firma una sola vez (decisión del 16 de diciembre de 2026) y la heredan sus órdenes, también las que
 *   ya tenía abiertas sin firmar. Vuelve a firmar si se publica otra versión. Un menor de edad no puede.
 * - Si la orden requiere acompañante, firma el acompañante en esa orden (sus datos salen de ella).
 * - Un texto en borrador solo se firma fuera de producción (config consentimientos.permitir_borrador).
 * - Una orden se firma una sola vez; lo firmado no cambia.
 */
class RegistrarConsentimiento
{
    public function __construct(private readonly HeredarConsentimiento $heredar) {}

    /**
     * @param  array<string, int|string|null>  $textosAceptados  Tipo de documento => id del texto mostrado y aceptado.
     * @return Collection<int, Consentimiento>
     *
     * @throws ValidationException
     */
    public function __invoke(Orden|Paciente $titular, array $textosAceptados, mixed $firma, User $registrador): Collection
    {
        if ($titular instanceof Paciente && ! $titular->puedeFirmar()) {
            throw ValidationException::withMessages(['orden' => 'Este paciente no puede firmar: es menor de edad o su registro está incompleto.']);
        }

        if ($this->yaFirmo($titular)) {
            throw $this->repetida($titular);
        }

        $textos = $this->textosAceptados($textosAceptados);
        $bytes = FirmaDibujada::bytes($firma);

        if ($bytes === null) {
            throw ValidationException::withMessages(['firma' => 'Falta la firma: pida que firme en el recuadro.']);
        }

        [$firmante, $nombre, $documento] = $this->firmante($titular);

        $disco = Storage::disk((string) config('registro.disco_archivos'));
        $ruta = config('consentimientos.carpeta_firmas').'/'.Str::uuid().'.png';
        $disco->put($ruta, $bytes);

        try {
            return DB::transaction(function () use ($titular, $textos, $firmante, $nombre, $documento, $ruta, $bytes, $registrador) {
                $titular->newQuery()->whereKey($titular->id)->lockForUpdate()->first();

                $firmadoEn = now();
                $consentimientos = new Collection;

                // Si solo cambió la versión de uno, lo que el paciente ya había firmado del otro sigue valiendo.
                $yaFirmados = $titular instanceof Paciente ? $titular->consentimientos()->pluck('texto_legal_id')->all() : [];

                foreach ($textos as $texto) {
                    if (in_array($texto->id, $yaFirmados, true)) {
                        continue;
                    }

                    $consentimientos->push($titular->consentimientos()->create([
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

                if ($titular instanceof Paciente) {
                    $titular->ordenes()->conExamenesAbiertos()->get()->each(fn (Orden $orden) => ($this->heredar)($orden));
                }

                return $consentimientos;
            });
        } catch (Throwable $e) {
            $disco->delete($ruta);

            if ($e instanceof UniqueConstraintViolationException) {
                throw $this->repetida($titular);
            }

            throw $e;
        }
    }

    private function yaFirmo(Orden|Paciente $titular): bool
    {
        return $titular instanceof Paciente ? $titular->firmaVigente()->isNotEmpty() : $titular->consentimientos()->exists();
    }

    private function repetida(Orden|Paciente $titular): ValidationException
    {
        return ValidationException::withMessages([
            'orden' => $titular instanceof Paciente ? 'Este paciente ya firmó.' : 'Esta orden ya tiene el consentimiento firmado.',
        ]);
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
    private function firmante(Orden|Paciente $titular): array
    {
        if ($titular instanceof Orden && $titular->requiere_acompanante) {
            return [Firmante::Acompanante, (string) $titular->acompanante_nombre, (string) $titular->acompanante_documento];
        }

        $paciente = $titular instanceof Orden ? $titular->paciente : $titular;

        return [Firmante::Paciente, $paciente->nombre_completo, $paciente->numero_documento];
    }
}
