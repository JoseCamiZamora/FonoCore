<?php

namespace App\Models;

use App\Enums\TipoDocumentoExamen;
use App\Support\Documentos\CertificadosDeSuEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * PDF de un examen cerrado (HC-F5-01; plan §3.8). Lo crea GenerarDocumentoExamen y no cambia: una nota aclaratoria
 * genera la versión siguiente de la historia. El archivo está en el disco privado y se comprueba con su SHA-256.
 *
 * Un usuario de empresa solo encuentra los certificados de la suya (CertificadosDeSuEmpresa, HC-F5-02).
 *
 * @property int $id
 * @property int $examen_id
 * @property TipoDocumentoExamen $tipo
 * @property int $version
 * @property string $codigo Código de verificación impreso en el pie
 * @property string $ruta
 * @property string $sha256
 * @property int $bytes
 * @property bool $es_borrador Salió marcado «Sin validez»
 * @property CarbonImmutable $generado_en
 * @property-read Examen $examen
 * @property-read Collection<int, DescargaCertificado> $descargas
 */
#[ScopedBy(CertificadosDeSuEmpresa::class)]
class DocumentoExamen extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'documentos_examen';

    protected $fillable = ['tipo', 'version', 'codigo', 'ruta', 'sha256', 'bytes', 'es_borrador', 'generado_en'];

    protected function casts(): array
    {
        return [
            'tipo' => TipoDocumentoExamen::class,
            'version' => 'integer',
            'bytes' => 'integer',
            'es_borrador' => 'boolean',
            'generado_en' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un documento generado no se modifica: se genera otra versión.'));
        static::deleting(fn () => throw new LogicException('Un documento generado no se borra.'));
    }

    /** Nombre del archivo al descargarlo, sin datos del trabajador. */
    public function nombreArchivo(): string
    {
        return "{$this->tipo->value}-{$this->examen->orden->numero}-{$this->examen->tipoExamen->codigo}-v{$this->version}.pdf";
    }

    /**
     * Lo que una empresa puede ver: los certificados de los exámenes que contrató (convenio de la orden; nunca la
     * usuaria ni la empresa actual del trabajador), solo en su versión vigente y sin los marcados «Sin validez».
     *
     * Si una corrección está en la cola, el certificado anterior ya no es el vigente: no se entrega uno equivocado.
     *
     * @param  Builder<covariant DocumentoExamen>  $consulta
     */
    public static function filtrarParaEmpresa(Builder $consulta, int $empresaId): void
    {
        $consulta
            ->where('documentos_examen.tipo', TipoDocumentoExamen::Certificado)
            ->whereHas('examen.orden', fn ($q) => $q->where('empresa_convenio_id', $empresaId))
            ->whereRaw('documentos_examen.version = 1 + (select count(*) from notas_aclaratorias n where n.examen_id = documentos_examen.examen_id and n.certificado_resultado is not null)')
            ->when(! config('portal.mostrar_sin_validez'), fn ($q) => $q->where('documentos_examen.es_borrador', false));
    }

    /** @return HasMany<DescargaCertificado, $this> */
    public function descargas(): HasMany
    {
        return $this->hasMany(DescargaCertificado::class, 'documento_id')->latest('descargado_en');
    }

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }
}
