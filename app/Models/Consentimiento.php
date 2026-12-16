<?php

namespace App\Models;

use App\Enums\Firmante;
use App\Enums\TipoTextoLegal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Documento firmado (HC-F1-06): consentimiento informado o autorización de datos, con la versión exacta del texto. Es
 * del paciente (su firma única) o de una orden; "origen" es la del paciente de la que se heredó. Lo crea la Acción RegistrarConsentimiento; lo firmado no se edita ni se borra.
 *
 * @property int $id
 * @property int|null $orden_id
 * @property int|null $paciente_id
 * @property int|null $origen_id
 * @property TipoTextoLegal $tipo
 * @property int $texto_legal_id
 * @property Firmante $firmante
 * @property string $firmante_nombre
 * @property string $firmante_documento
 * @property string $firma_ruta
 * @property string $firma_sha256
 * @property CarbonImmutable $firmado_en
 * @property int $registrado_por
 * @property-read Orden|null $orden
 * @property-read Paciente|null $paciente
 * @property-read Consentimiento|null $origen
 * @property-read TextoLegal $textoLegal
 * @property-read User $registrador
 */
class Consentimiento extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'consentimientos';

    protected $fillable = [
        'tipo', 'texto_legal_id', 'firmante', 'firmante_nombre', 'firmante_documento',
        'firma_ruta', 'firma_sha256', 'firmado_en', 'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoTextoLegal::class,
            'firmante' => Firmante::class,
            'firmado_en' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un consentimiento firmado no se modifica.'));
        static::deleting(fn () => throw new LogicException('Un consentimiento firmado no se borra.'));
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    /** @return BelongsTo<Paciente, $this> */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    /** @return BelongsTo<self, $this> */
    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origen_id');
    }

    /** @return BelongsTo<TextoLegal, $this> */
    public function textoLegal(): BelongsTo
    {
        return $this->belongsTo(TextoLegal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function registrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
