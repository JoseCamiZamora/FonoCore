<?php

namespace App\Support\Reportes;

use App\Enums\EstadoExamen;
use App\Models\Examen;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtros del listado de exámenes cerrados (HC-F5-02). La pantalla y el Excel usan este mismo objeto, así el archivo
 * trae exactamente lo que se ve.
 */
final readonly class FiltroExamenesCerrados
{
    /** Valor del filtro de convenio para las órdenes sin empresa. */
    public const INDEPENDIENTES = 'independientes';

    private function __construct(
        private ?CarbonImmutable $desde,
        private ?CarbonImmutable $hasta,
        private string $convenio,
        private string $usuaria,
        private string $examen,
    ) {}

    /** @return array<string, list<string>> */
    public static function reglas(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'convenio' => ['nullable', 'regex:/\A(\d{1,18}|'.self::INDEPENDIENTES.')\z/'],
            'usuaria' => ['nullable', 'regex:/\A\d{1,18}\z/'],
            'examen' => ['nullable', 'regex:/\A\d{1,18}\z/'],
        ];
    }

    /** @param  array<string, mixed>  $datos  Ya validados con reglas() */
    public static function desde(array $datos): self
    {
        $texto = fn (string $clave) => is_scalar($datos[$clave] ?? null) ? (string) $datos[$clave] : '';
        $fecha = fn (string $clave) => $texto($clave) === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', $texto($clave), config('app.timezone'));

        return new self($fecha('desde'), $fecha('hasta'), $texto('convenio'), $texto('usuaria'), $texto('examen'));
    }

    /** @return Builder<Examen> */
    public function consulta(): Builder
    {
        return Examen::query()
            ->with(['tipoExamen', 'profesional.usuario', 'orden.tipoEvaluacion', 'orden.empresaConvenio', 'orden.empresaUsuaria', 'orden.paciente.tipoDocumento'])
            ->where('estado', EstadoExamen::Cerrado)
            ->when($this->desde, fn (Builder $q, CarbonImmutable $dia) => $q->where('cerrado_en', '>=', $dia))
            ->when($this->hasta, fn (Builder $q, CarbonImmutable $dia) => $q->where('cerrado_en', '<', $dia->addDay()))
            ->when($this->examen !== '', fn (Builder $q) => $q->where('tipo_examen_id', (int) $this->examen))
            ->when($this->convenio !== '' || $this->usuaria !== '', fn (Builder $q) => $q->whereHas('orden', fn ($o) => $o
                ->when($this->convenio === self::INDEPENDIENTES, fn ($o) => $o->whereNull('empresa_convenio_id'))
                ->when(ctype_digit($this->convenio), fn ($o) => $o->where('empresa_convenio_id', (int) $this->convenio))
                ->when($this->usuaria !== '', fn ($o) => $o->where('empresa_usuaria_id', (int) $this->usuaria))))
            ->orderByDesc('cerrado_en')
            ->orderByDesc('id');
    }
}
