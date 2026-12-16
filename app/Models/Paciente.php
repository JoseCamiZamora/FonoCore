<?php

namespace App\Models;

use App\Enums\TipoTextoLegal;
use App\Enums\Zona;
use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\Cuoc;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\EstadoCivil;
use App\Models\Catalogos\GrupoEtnico;
use App\Models\Catalogos\IdentidadGenero;
use App\Models\Catalogos\Municipio;
use App\Models\Catalogos\NivelEducativo;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoDocumento;
use App\Support\Auditoria\DatoReservado;
use App\Support\Pacientes\Edad;
use Carbon\CarbonImmutable;
use Database\Factories\PacienteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Paciente (HC-F1-04, plan §4.2). La identificación vive aquí y las órdenes y exámenes la heredan
 * (CLAUDE.md, regla 3). No se borra ni se desactiva (plan §4.3).
 *
 * Las rutas de la foto y del certificado, y "registro_completo", no son asignables en bloque:
 * solo los fijan las Acciones RegistrarPaciente y ActualizarPaciente.
 *
 * @property int $id
 * @property int $tipo_documento_id
 * @property string $numero_documento
 * @property string $primer_nombre
 * @property string|null $segundo_nombre
 * @property string $primer_apellido
 * @property string|null $segundo_apellido
 * @property int|null $sexo_id
 * @property int|null $nacionalidad_id
 * @property CarbonImmutable|null $fecha_nacimiento
 * @property string|null $foto_ruta
 * @property int|null $municipio_id
 * @property string|null $direccion
 * @property Zona|null $zona
 * @property string|null $telefono
 * @property string|null $telefono_secundario
 * @property string|null $correo
 * @property int|null $eps_id
 * @property int|null $arl_id
 * @property int|null $afp_id
 * @property int|null $identidad_genero_id
 * @property int|null $grupo_etnico_id
 * @property int|null $estado_civil_id
 * @property int|null $nivel_educativo_id
 * @property int|null $cuoc_id
 * @property string|null $composicion_familiar
 * @property bool $tiene_discapacidad
 * @property string|null $certificado_discapacidad_ruta
 * @property int|null $empresa_id
 * @property bool $es_independiente
 * @property bool $registro_completo
 * @property-read string $nombre_completo
 * @property-read TipoDocumento $tipoDocumento
 * @property-read Empresa|null $empresa
 * @property-read Municipio|null $municipio
 * @property-read Eps|null $eps
 * @property-read Cuoc|null $ocupacion
 * @property-read Collection<int, Orden> $ordenes
 */
class Paciente extends Model implements Auditable
{
    use AuditableTrait;

    /** @use HasFactory<PacienteFactory> */
    use HasFactory;

    protected $fillable = [
        'tipo_documento_id', 'numero_documento',
        'primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido',
        'sexo_id', 'nacionalidad_id', 'fecha_nacimiento',
        'municipio_id', 'direccion', 'zona', 'telefono', 'telefono_secundario', 'correo',
        'eps_id', 'arl_id', 'afp_id',
        'identidad_genero_id', 'grupo_etnico_id', 'estado_civil_id', 'nivel_educativo_id', 'cuoc_id',
        'composicion_familiar', 'tiene_discapacidad', 'empresa_id', 'es_independiente',
    ];

    protected $attributes = [
        'tiene_discapacidad' => false,
        'es_independiente' => false,
        'registro_completo' => false,
    ];

    /**
     * La discapacidad es un dato sensible (Ley 1581 de 2012): la auditoría guarda que cambió, no el valor,
     * porque el Super admin consulta la auditoría (decisión del 11 de diciembre de 2026).
     *
     * @var array<string, class-string>
     */
    protected $attributeModifiers = [
        'tiene_discapacidad' => DatoReservado::class,
        'certificado_discapacidad_ruta' => DatoReservado::class,
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'immutable_date',
            'zona' => Zona::class,
            'tiene_discapacidad' => 'boolean',
            'es_independiente' => 'boolean',
            'registro_completo' => 'boolean',
        ];
    }

    public function getNombreCompletoAttribute(): string
    {
        return collect([$this->primer_nombre, $this->segundo_nombre, $this->primer_apellido, $this->segundo_apellido])
            ->filter(fn (?string $parte) => $parte !== null && $parte !== '')
            ->implode(' ');
    }

    public function edad(?CarbonImmutable $hoy = null): ?int
    {
        return $this->fecha_nacimiento
            ? Edad::enAnios($this->fecha_nacimiento, $hoy ?? CarbonImmutable::today())
            : null;
    }

    /**
     * Busca por inicio del número de documento ("1032") o por palabras del nombre, sin tildes ni
     * mayúsculas y en cualquier orden ("perez juan" encuentra a "Juan Pérez").
     *
     * @param  Builder<self>  $query
     */
    public function scopeBuscar(Builder $query, string $texto): void
    {
        $texto = trim($texto);

        if ($texto === '') {
            return;
        }

        $documento = strtoupper(str_replace(['.', ' ', ','], '', $texto));
        $palabras = preg_split('/\s+/u', $texto) ?: [];

        $query->where(function (Builder $q) use ($documento, $palabras) {
            $q->where(function (Builder $nombre) use ($palabras) {
                foreach ($palabras as $palabra) {
                    $nombre->whereRaw(
                        "f_unaccent(lower(primer_nombre || ' ' || coalesce(segundo_nombre, '') || ' ' || primer_apellido || ' ' || coalesce(segundo_apellido, ''))) like f_unaccent(lower(?))",
                        ['%'.addcslashes($palabra, '\\%_').'%'],
                    );
                }
            });

            if (preg_match('/^[A-Z0-9-]+$/', $documento) === 1) {
                $q->orWhere('numero_documento', 'like', addcslashes($documento, '\\%_').'%');
            }
        });
    }

    /** @return BelongsTo<TipoDocumento, $this> */
    public function tipoDocumento(): BelongsTo
    {
        return $this->belongsTo(TipoDocumento::class);
    }

    /** @return BelongsTo<Sexo, $this> */
    public function sexo(): BelongsTo
    {
        return $this->belongsTo(Sexo::class);
    }

    /** @return BelongsTo<Pais, $this> */
    public function nacionalidad(): BelongsTo
    {
        return $this->belongsTo(Pais::class, 'nacionalidad_id');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    /** @return BelongsTo<Eps, $this> */
    public function eps(): BelongsTo
    {
        return $this->belongsTo(Eps::class);
    }

    /** @return BelongsTo<Arl, $this> */
    public function arl(): BelongsTo
    {
        return $this->belongsTo(Arl::class);
    }

    /** @return BelongsTo<Afp, $this> */
    public function afp(): BelongsTo
    {
        return $this->belongsTo(Afp::class);
    }

    /** @return BelongsTo<IdentidadGenero, $this> */
    public function identidadGenero(): BelongsTo
    {
        return $this->belongsTo(IdentidadGenero::class);
    }

    /** @return BelongsTo<GrupoEtnico, $this> */
    public function grupoEtnico(): BelongsTo
    {
        return $this->belongsTo(GrupoEtnico::class);
    }

    /** @return BelongsTo<EstadoCivil, $this> */
    public function estadoCivil(): BelongsTo
    {
        return $this->belongsTo(EstadoCivil::class);
    }

    /** @return BelongsTo<NivelEducativo, $this> */
    public function nivelEducativo(): BelongsTo
    {
        return $this->belongsTo(NivelEducativo::class);
    }

    /** @return BelongsTo<Cuoc, $this> */
    public function ocupacion(): BelongsTo
    {
        return $this->belongsTo(Cuoc::class, 'cuoc_id');
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return HasMany<Orden, $this> */
    public function ordenes(): HasMany
    {
        return $this->hasMany(Orden::class);
    }

    /**
     * Lo que el paciente firmó por su cuenta (no lo de cada orden).
     *
     * @return HasMany<Consentimiento, $this>
     */
    public function consentimientos(): HasMany
    {
        return $this->hasMany(Consentimiento::class);
    }

    /**
     * Su firma única, si cubre la versión vigente de todos los textos (la más reciente primero); si no, vacía.
     *
     * @return Collection<int, Consentimiento>
     */
    public function firmaVigente(): Collection
    {
        $vigentes = array_map(fn (TipoTextoLegal $tipo) => TextoLegal::vigente($tipo)?->id, TipoTextoLegal::cases());
        $firmados = $this->consentimientos()->whereIn('texto_legal_id', array_filter($vigentes))
            ->orderByDesc('firmado_en')->orderBy('id')->get();

        return $firmados->count() === count($vigentes) ? $firmados : new Collection;
    }

    /** Firma por sí mismo con el registro completo y siendo mayor de edad. Por un menor firma el acompañante, en la orden. */
    public function puedeFirmar(): bool
    {
        return $this->registro_completo && ($this->edad() ?? 0) >= (int) config('ordenes.mayoria_de_edad');
    }
}
