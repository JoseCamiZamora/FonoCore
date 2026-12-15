<?php

namespace App\Models;

use App\Enums\TipoDocumentoExamen;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * PDF de un examen cerrado (HC-F5-01; plan §3.8). Lo crea GenerarDocumentoExamen y no cambia: una nota aclaratoria
 * genera la versión siguiente de la historia. El archivo está en el disco privado y se comprueba con su SHA-256.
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
 */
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

    /** @return BelongsTo<Examen, $this> */
    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class);
    }
}
