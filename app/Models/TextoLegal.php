<?php

namespace App\Models;

use App\Enums\TipoTextoLegal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Versión publicada de un texto legal (HC-F1-06). Una versión publicada no cambia ni se borra: un cambio es
 * una versión nueva (CLAUDE.md, mismo principio que las plantillas). La publica TextosLegalesSeeder.
 *
 * @property int $id
 * @property TipoTextoLegal $tipo
 * @property int $version
 * @property string $titulo
 * @property string $contenido
 * @property string $sha256
 * @property bool $es_borrador
 * @property CarbonImmutable $publicado_en
 */
class TextoLegal extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'textos_legales';

    protected $fillable = ['tipo', 'version', 'titulo', 'contenido', 'sha256', 'es_borrador', 'publicado_en'];

    protected function casts(): array
    {
        return [
            'tipo' => TipoTextoLegal::class,
            'version' => 'integer',
            'es_borrador' => 'boolean',
            'publicado_en' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una versión publicada de un texto legal no cambia: publique una versión nueva.'));
        static::deleting(fn () => throw new LogicException('Los textos legales publicados no se borran.'));
    }

    /**
     * La versión vigente (la más alta publicada) de un tipo.
     */
    public static function vigente(TipoTextoLegal $tipo): ?self
    {
        return self::query()->where('tipo', $tipo->value)->orderByDesc('version')->first();
    }

    /** @param  Builder<self>  $query */
    public function scopeDeTipo(Builder $query, TipoTextoLegal $tipo): void
    {
        $query->where('tipo', $tipo->value);
    }

    /**
     * Párrafos del texto (separados por una línea en blanco), para mostrarlos escapados en pantalla.
     *
     * @return list<string>
     */
    public function parrafos(): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R\s*\R/u', $this->contenido) ?: []),
            fn (string $parrafo) => $parrafo !== '',
        ));
    }
}
