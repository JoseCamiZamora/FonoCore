<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Descarga de un certificado desde el portal de empresa (HC-F5-02): quién y cuándo. Es un registro: no se edita ni se
 * borra, y por eso no pasa por la auditoría.
 *
 * @property int $id
 * @property int $documento_id
 * @property int $usuario_id
 * @property int $empresa_id
 * @property CarbonImmutable $descargado_en
 * @property-read DocumentoExamen $documento
 * @property-read User $usuario
 * @property-read Empresa $empresa
 */
class DescargaCertificado extends Model
{
    public $timestamps = false;

    protected $table = 'descargas_certificado';

    protected $fillable = ['usuario_id', 'empresa_id', 'descargado_en'];

    protected function casts(): array
    {
        return ['descargado_en' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El registro de una descarga no se modifica.'));
        static::deleting(fn () => throw new LogicException('El registro de una descarga no se borra.'));
    }

    /** @return BelongsTo<DocumentoExamen, $this> */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoExamen::class, 'documento_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
