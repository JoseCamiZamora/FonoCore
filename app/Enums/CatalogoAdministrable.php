<?php

namespace App\Enums;

use App\Models\Catalogos\Catalogo;
use App\Models\Catalogos\CatalogoOficial;
use App\Models\Catalogos\Enfasis;
use App\Models\Catalogos\EstadoCivil;
use App\Models\Catalogos\FuenteExposicion;
use App\Models\Catalogos\IdentidadGenero;
use App\Models\Catalogos\NivelEducativo;
use App\Models\Catalogos\RangoSalarial;
use App\Models\Catalogos\Recomendacion;
use App\Models\Catalogos\Remision;
use App\Models\Catalogos\TipoEvaluacion;
use App\Models\Catalogos\TipoExamen;
use App\Models\Catalogos\Turno;

/**
 * Catálogos que se administran en /admin/catalogos (HC-F1-03).
 * Los internos se crean y editan; los oficiales (CatalogoImportable) solo se activan o desactivan:
 * su contenido viene de la fuente y se actualiza con catalogos:importar.
 */
enum CatalogoAdministrable: string
{
    // Internos (editables)
    case IdentidadesGenero = 'identidades-genero';
    case EstadosCiviles = 'estados-civiles';
    case NivelesEducativos = 'niveles-educativos';
    case TiposExamen = 'tipos-examen';
    case TiposEvaluacion = 'tipos-evaluacion';
    case Enfasis = 'enfasis';
    case Turnos = 'turnos';
    case RangosSalariales = 'rangos-salariales';
    case FuentesExposicion = 'fuentes-exposicion';
    case Recomendaciones = 'recomendaciones';
    case Remisiones = 'remisiones';

    // Oficiales (solo activar o desactivar)
    case TiposDocumento = 'tipos-documento';
    case Sexos = 'sexos';
    case GruposEtnicos = 'grupos-etnicos';
    case Paises = 'paises';
    case Departamentos = 'departamentos';
    case Municipios = 'municipios';
    case Eps = 'eps';
    case Arl = 'arl';
    case Afp = 'afp';
    case Cuoc = 'cuoc';
    case CuocDenominaciones = 'cuoc-denominaciones';
    case Cie11 = 'cie11';
    case Cie10 = 'cie10';

    public function nombre(): string
    {
        return match ($this) {
            self::IdentidadesGenero => 'Identidad de género',
            self::EstadosCiviles => 'Estado civil',
            self::NivelesEducativos => 'Nivel educativo',
            self::TiposExamen => 'Tipos de examen',
            self::TiposEvaluacion => 'Tipos de evaluación',
            self::Enfasis => 'Énfasis',
            self::Turnos => 'Turnos',
            self::RangosSalariales => 'Rangos salariales',
            self::FuentesExposicion => 'Fuentes de exposición a riesgo',
            self::Recomendaciones => 'Recomendaciones',
            self::Remisiones => 'Remisiones',
            self::TiposDocumento => 'Tipos de documento',
            self::Sexos => 'Sexo biológico',
            self::GruposEtnicos => 'Grupo étnico',
            self::Paises => 'Países',
            self::Departamentos => 'Departamentos',
            self::Municipios => 'Municipios',
            self::Eps => 'EPS',
            self::Arl => 'ARL',
            self::Afp => 'AFP',
            self::Cuoc => 'Ocupaciones (CUOC)',
            self::CuocDenominaciones => 'Denominaciones CUOC',
            self::Cie11 => 'CIE-11',
            self::Cie10 => 'CIE-10',
        };
    }

    /** @return class-string<Catalogo> */
    public function modelo(): string
    {
        return match ($this) {
            self::IdentidadesGenero => IdentidadGenero::class,
            self::EstadosCiviles => EstadoCivil::class,
            self::NivelesEducativos => NivelEducativo::class,
            self::TiposExamen => TipoExamen::class,
            self::TiposEvaluacion => TipoEvaluacion::class,
            self::Enfasis => Enfasis::class,
            self::Turnos => Turno::class,
            self::RangosSalariales => RangoSalarial::class,
            self::FuentesExposicion => FuenteExposicion::class,
            self::Recomendaciones => Recomendacion::class,
            self::Remisiones => Remision::class,
            default => CatalogoImportable::from($this->value)->modelo(),
        };
    }

    public function esOficial(): bool
    {
        return is_subclass_of($this->modelo(), CatalogoOficial::class);
    }

    /**
     * Columnas propias de un catálogo interno además de código, nombre y orden.
     *
     * @return array<string, string> columna => etiqueta
     */
    public function camposExtra(): array
    {
        return match ($this) {
            self::TiposExamen => ['especialidad' => 'Especialidad'],
            self::Recomendaciones => ['tipo_examen_id' => 'Tipo de examen', 'en_certificado' => 'Sale en el certificado de la empresa'],
            self::Remisiones => ['tipo_examen_id' => 'Tipo de examen', 'pide_destino' => 'Pide escribir a quién se remite'],
            default => [],
        };
    }

    /**
     * Si un campo extra se elige de una lista (y no se escribe), sus opciones: id => nombre, solo las activas.
     *
     * @return array<int, string>|null
     */
    public function opcionesExtra(string $campo): ?array
    {
        return match ([$this, $campo]) {
            [self::Recomendaciones, 'tipo_examen_id'], [self::Remisiones, 'tipo_examen_id'] => TipoExamen::activos()->orderBy('orden')->pluck('nombre', 'id')->all(),
            [self::Recomendaciones, 'en_certificado'], [self::Remisiones, 'pide_destino'] => [1 => 'Sí', 0 => 'No'],
            default => null,
        };
    }

    /** @return list<self> */
    public static function internos(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => ! $c->esOficial()));
    }

    /** @return list<self> */
    public static function oficiales(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c->esOficial()));
    }
}
