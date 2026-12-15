<?php

namespace App\Support\Documentos;

use App\Models\DocumentoExamen;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Qué certificados trae «Descargar varios» del portal (HC-F5-04). La pantalla, que los cuenta, y el ZIP usan este mismo
 * objeto. Solo acota: qué puede ver la empresa lo decide DocumentoExamen::filtrarParaEmpresa.
 */
final readonly class FiltroCertificados
{
    private function __construct(
        public string $desde,
        public string $hasta,
        public string $examen,
        public bool $nuevos,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public static function validar(array $datos): self
    {
        $meses = (int) config('portal.meses_por_descarga');

        $limpios = Validator::make($datos, [
            'desde' => ['bail', 'required', 'date_format:Y-m-d'],
            'hasta' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:desde', function (string $campo, mixed $hasta, Closure $falla) use ($datos, $meses) {
                $desde = self::dia($datos['desde'] ?? null);

                if ($desde !== null && self::dia($hasta)?->greaterThan($desde->addMonthsNoOverflow($meses))) {
                    $falla("El periodo puede ser de hasta {$meses} meses. Acorte las fechas.");
                }
            }],
            'examen' => ['nullable', 'regex:/\A\d{1,18}\z/'],
            'nuevos' => ['boolean'],
        ], [
            'desde.required' => 'Escriba la fecha inicial.',
            'desde.date_format' => 'Escriba la fecha inicial.',
            'hasta.required' => 'Escriba la fecha final.',
            'hasta.date_format' => 'Escriba la fecha final.',
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ])->validate();

        return new self($limpios['desde'], $limpios['hasta'], (string) ($limpios['examen'] ?? ''), (bool) ($limpios['nuevos'] ?? false));
    }

    /** @return array{desde: string, hasta: string, examen: string, nuevos: bool} */
    public function datos(): array
    {
        return ['desde' => $this->desde, 'hasta' => $this->hasta, 'examen' => $this->examen, 'nuevos' => $this->nuevos];
    }

    /**
     * Los certificados de la empresa, por fecha del examen. «Nuevos» son los que ningún usuario de la empresa ha
     * descargado en su versión vigente: uno corregido vuelve a ser nuevo.
     *
     * @return Builder<DocumentoExamen>
     */
    public function consulta(int $empresaId): Builder
    {
        $consulta = DocumentoExamen::query()
            ->whereHas('examen', fn ($q) => $q
                ->where('iniciado_en', '>=', self::dia($this->desde))
                ->where('iniciado_en', '<', self::dia($this->hasta)?->addDay())
                ->when($this->examen !== '', fn ($q) => $q->where('tipo_examen_id', (int) $this->examen)))
            ->when($this->nuevos, fn ($q) => $q->whereDoesntHave('descargas', fn ($d) => $d->where('empresa_id', $empresaId)));
        DocumentoExamen::filtrarParaEmpresa($consulta, $empresaId);

        return $consulta;
    }

    public function nombreArchivo(): string
    {
        return "certificados-{$this->desde}-a-{$this->hasta}.zip";
    }

    private static function dia(mixed $fecha): ?CarbonImmutable
    {
        return is_string($fecha) && CarbonImmutable::canBeCreatedFromFormat($fecha, 'Y-m-d')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $fecha, config('app.timezone'))
            : null;
    }
}
