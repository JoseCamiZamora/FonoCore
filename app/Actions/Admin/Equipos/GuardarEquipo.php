<?php

namespace App\Actions\Admin\Equipos;

use App\Models\Equipo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Crea un audiómetro o actualiza sus datos y su calibración (HC-F3-03). Las historias ya cerradas conservan la
 * calibración que tenía el día del examen (EncabezadoHistoria), así que actualizarla no cambia el pasado.
 */
class GuardarEquipo
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(?Equipo $equipo, array $datos): Equipo
    {
        $limpios = array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_intersect_key($datos, array_flip(['nombre', 'serie', 'calibrado_en', 'vence_en'])));

        Validator::make($limpios, [
            'nombre' => ['required', 'string', 'max:100'],
            'serie' => ['required', 'string', 'max:60', Rule::unique('equipos', 'serie')->ignore($equipo?->id)],
            'calibrado_en' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'vence_en' => ['required', 'date_format:Y-m-d', 'after:calibrado_en'],
        ], [
            'serie.unique' => 'Ya hay un equipo con esa serie.',
            'vence_en.after' => 'El vencimiento debe ser después de la calibración.',
        ], [
            'nombre' => 'nombre',
            'serie' => 'serie',
            'calibrado_en' => 'fecha de calibración',
            'vence_en' => 'vencimiento',
        ])->validate();

        $equipo ??= new Equipo;
        $equipo->fill($limpios)->save();

        return $equipo;
    }
}
