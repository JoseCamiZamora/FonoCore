<?php

namespace App\Models;

use App\Domain\Plantillas\Plantilla;
use App\Models\Catalogos\TipoExamen;
use Carbon\CarbonImmutable;
use Database\Factories\PlantillaExamenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Versión publicada de una plantilla de examen (HC-F3-01; CLAUDE.md, regla 2). No cambia ni se borra: un cambio es
 * una versión nueva. La publica la Acción PublicarPlantillas desde plantillas/{examen}/v{n}.json.
 *
 * @property int $id
 * @property int $tipo_examen_id
 * @property int $version
 * @property array<string, mixed> $definicion
 * @property string $sha256
 * @property bool $es_borrador
 * @property CarbonImmutable $publicado_en
 * @property-read TipoExamen $tipoExamen
 */
class PlantillaExamen extends Model implements Auditable
{
    use AuditableTrait;

    /** @use HasFactory<PlantillaExamenFactory> */
    use HasFactory;

    protected $table = 'plantillas_examen';

    protected $fillable = ['tipo_examen_id', 'version', 'definicion', 'sha256', 'es_borrador', 'publicado_en'];

    /**
     * La definición está en el repositorio; se audita su SHA-256.
     *
     * @var list<string>
     */
    protected $auditExclude = ['definicion'];

    private ?Plantilla $leida = null;

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'definicion' => 'array',
            'es_borrador' => 'boolean',
            'publicado_en' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una versión publicada de una plantilla no cambia: publique una versión nueva.'));
        static::deleting(fn () => throw new LogicException('Las plantillas publicadas no se borran.'));
    }

    /**
     * La versión con la que se abre una historia nueva: la más alta publicada. Las de borrador (sin aprobación de
     * la profesional) solo cuentan donde config('clinico.permitir_plantilla_borrador') lo permite.
     */
    public static function vigente(int $tipoExamenId): ?self
    {
        return self::query()
            ->where('tipo_examen_id', $tipoExamenId)
            ->when(! config('clinico.permitir_plantilla_borrador'), fn ($q) => $q->where('es_borrador', false))
            ->orderByDesc('version')
            ->first();
    }

    public function plantilla(): Plantilla
    {
        return $this->leida ??= Plantilla::desde($this->definicion);
    }

    /** @return BelongsTo<TipoExamen, $this> */
    public function tipoExamen(): BelongsTo
    {
        return $this->belongsTo(TipoExamen::class);
    }
}
