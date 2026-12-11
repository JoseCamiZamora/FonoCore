<?php

namespace App\Models\Catalogos;

use Illuminate\Database\Eloquent\Builder;

/**
 * Tipos de documento de identificación (tabla de referencia TipoIdPISIS de SISPRO).
 *
 * Qué documentos son colombianos y cuáles no sirven para identificar a un paciente se configura en
 * config/registro.php, no en la tabla: la importación oficial reescribe la tabla y no debe borrar esa decisión.
 *
 * @property int $id
 * @property string $codigo
 * @property string $nombre
 * @property bool $activo
 */
class TipoDocumento extends CatalogoOficial
{
    protected $table = 'tipos_documento';

    /**
     * Documento expedido en Colombia: con él la nacionalidad es colombiana y no se pregunta el país.
     * Con cualquier otro (extranjería, pasaporte, PPT, sin identificación...) se pide la nacionalidad.
     */
    public function esColombiano(): bool
    {
        return in_array($this->codigo, $this->codigosDeConfiguracion('registro.documentos_colombianos'), true);
    }

    /**
     * Tipos que se ofrecen al registrar un paciente: activos y que identifican a una persona (no el NIT).
     *
     * @param  Builder<static>  $query
     */
    public function scopeParaPacientes(Builder $query): void
    {
        $query->activos()->whereNotIn('codigo', $this->codigosDeConfiguracion('registro.documentos_no_paciente'));
    }

    /** @return list<string> */
    private function codigosDeConfiguracion(string $clave): array
    {
        $codigos = config($clave, []);

        return is_array($codigos) ? array_values(array_map('strval', $codigos)) : [];
    }
}
