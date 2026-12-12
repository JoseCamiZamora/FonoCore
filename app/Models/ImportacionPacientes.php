<?php

namespace App\Models;

use App\Enums\EstadoImportacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Importación de pacientes desde un Excel (HC-F1-07). La crea ImportarPacientes y la procesa en cola
 * ProcesarImportacionPacientes. Cada paciente creado o actualizado queda auditado por su cuenta.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $usuario_id
 * @property string $nombre_archivo
 * @property string|null $ruta_archivo
 * @property EstadoImportacion $estado
 * @property int $total_filas
 * @property int $procesadas
 * @property int $creados
 * @property int $actualizados
 * @property int $rechazados
 * @property list<array{fila: int, documento: string, motivos: list<string>}> $rechazos
 * @property string|null $error
 * @property CarbonImmutable|null $terminada_en
 * @property CarbonImmutable $created_at
 * @property-read Empresa $empresa
 * @property-read User $usuario
 */
class ImportacionPacientes extends Model
{
    protected $table = 'importaciones_pacientes';

    protected $fillable = ['empresa_id', 'usuario_id', 'nombre_archivo', 'ruta_archivo'];

    protected $attributes = [
        'estado' => 'pendiente',
        'rechazos' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoImportacion::class,
            'rechazos' => 'array',
            'terminada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function porcentaje(): int
    {
        return $this->total_filas > 0 ? (int) floor($this->procesadas * 100 / $this->total_filas) : 0;
    }
}
