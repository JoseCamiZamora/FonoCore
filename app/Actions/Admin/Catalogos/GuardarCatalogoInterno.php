<?php

namespace App\Actions\Admin\Catalogos;

use App\Enums\CatalogoAdministrable;
use App\Models\Catalogos\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Crea o edita una opción de un catálogo interno (HC-F1-03). El código se fija al crear y no cambia:
 * otros registros y la configuración pueden referirse a él. Los catálogos oficiales no pasan por aquí.
 */
class GuardarCatalogoInterno
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(CatalogoAdministrable $catalogo, ?Catalogo $opcion, array $datos): Catalogo
    {
        if ($catalogo->esOficial()) {
            throw new InvalidArgumentException("El catálogo {$catalogo->value} es oficial: no se edita a mano.");
        }

        $modelo = $catalogo->modelo();
        $opcion ??= new $modelo;
        $tabla = $opcion->getTable();

        $limpios = [
            'codigo' => mb_strtolower(trim((string) ($datos['codigo'] ?? ''))),
            'nombre' => trim((string) preg_replace('/\s+/u', ' ', (string) ($datos['nombre'] ?? ''))),
            'orden' => $datos['orden'] ?? 0,
        ];
        $reglas = [
            'nombre' => ['required', 'string', 'max:150'],
            'orden' => ['required', 'integer', 'min:0', 'max:32767'],
        ];

        if (! $opcion->exists) {
            $reglas['codigo'] = ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/', Rule::unique($tabla, 'codigo')];
        }

        foreach ($catalogo->camposExtra() as $campo => $etiqueta) {
            $opciones = $catalogo->opcionesExtra($campo);

            if ($opciones === null) {
                $limpios[$campo] = trim((string) ($datos[$campo] ?? ''));
                $reglas[$campo] = ['required', 'string', 'max:100'];

                continue;
            }

            // Se elige de una lista: la opción que ya tenía vale aunque la hayan desactivado después.
            $valor = filter_var($datos[$campo] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
            $limpios[$campo] = $valor;
            $permitidas = array_keys($opciones);

            if ($opcion->exists) {
                $permitidas[] = (int) $opcion->getAttribute($campo);
            }

            $reglas[$campo] = ['required', 'integer', Rule::in($permitidas)];
        }

        Validator::make($limpios, $reglas, [
            'codigo.regex' => 'El código solo lleva minúsculas, números y guion bajo (por ejemplo: union_libre).',
        ], ['codigo' => 'código', 'nombre' => 'nombre', 'orden' => 'orden'] + array_map('mb_strtolower', $catalogo->camposExtra()))->validate();

        return DB::transaction(function () use ($opcion, $limpios) {
            if (! $opcion->exists) {
                $opcion->forceFill(['codigo' => $limpios['codigo']]);
            }

            unset($limpios['codigo']);
            $opcion->forceFill($limpios)->save();

            return $opcion;
        });
    }
}
