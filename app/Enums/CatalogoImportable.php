<?php

namespace App\Enums;

use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\CatalogoOficial;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Cie11;
use App\Models\Catalogos\Cuoc;
use App\Models\Catalogos\CuocDenominacion;
use App\Models\Catalogos\Departamento;
use App\Models\Catalogos\Eps;
use App\Models\Catalogos\GrupoEtnico;
use App\Models\Catalogos\Municipio;
use App\Models\Catalogos\Pais;
use App\Models\Catalogos\Sexo;
use App\Models\Catalogos\TipoDocumento;

/**
 * Catálogos oficiales que acepta "php artisan catalogos:importar".
 * El orden de los casos es el orden de carga: cada uno va después del que necesita (CUOC antes que sus
 * denominaciones, departamentos antes que municipios).
 */
enum CatalogoImportable: string
{
    case Cie10 = 'cie10';
    case Cie11 = 'cie11';
    case Cuoc = 'cuoc';
    case CuocDenominaciones = 'cuoc-denominaciones';
    case Eps = 'eps';
    case Arl = 'arl';
    case Afp = 'afp';
    case TiposDocumento = 'tipos-documento';
    case Paises = 'paises';
    case Sexos = 'sexos';
    case GruposEtnicos = 'grupos-etnicos';
    case Departamentos = 'departamentos';
    case Municipios = 'municipios';

    /** @return class-string<CatalogoOficial> */
    public function modelo(): string
    {
        return match ($this) {
            self::Cie10 => Cie10::class,
            self::Cie11 => Cie11::class,
            self::Cuoc => Cuoc::class,
            self::CuocDenominaciones => CuocDenominacion::class,
            self::Eps => Eps::class,
            self::Arl => Arl::class,
            self::Afp => Afp::class,
            self::TiposDocumento => TipoDocumento::class,
            self::Paises => Pais::class,
            self::Sexos => Sexo::class,
            self::GruposEtnicos => GrupoEtnico::class,
            self::Departamentos => Departamento::class,
            self::Municipios => Municipio::class,
        };
    }

    public function llevaNit(): bool
    {
        return in_array($this, [self::Eps, self::Arl, self::Afp], true);
    }

    /**
     * Columnas obligatorias además de "codigo" y "nombre".
     * - uri: identificador de la OMS (lo exige su licencia).
     * - capitulo: dos dígitos.
     * - es_hoja, es_residual: true/false.
     * - ocupacion: código CUOC ya importado al que pertenece la denominación.
     * - departamento: código DIVIPOLA ya importado del departamento del municipio.
     * - regimen: contributivo, subsidiado o ambos; codigos_alternos y codigos_movilidad: pueden ir vacíos.
     *
     * @return list<string>
     */
    public function columnasExtra(): array
    {
        return match ($this) {
            self::Cie11 => ['uri', 'capitulo', 'es_hoja', 'es_residual'],
            self::CuocDenominaciones => ['ocupacion'],
            self::Municipios => ['departamento'],
            self::Eps => ['regimen', 'codigos_alternos', 'codigos_movilidad'],
            default => [],
        };
    }

    /**
     * El catálogo tiene opciones propias de FonoCore (es_del_sistema) que no vienen en la fuente oficial:
     * la importación no las cuenta ni las desactiva.
     */
    public function tieneOpcionesDelSistema(): bool
    {
        return $this->modelo()::opcionesDelSistema() !== [];
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
