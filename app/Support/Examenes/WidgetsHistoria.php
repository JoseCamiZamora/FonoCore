<?php

namespace App\Support\Examenes;

use App\Domain\Audiometria\Parametros;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\Widget;
use App\Models\Equipo;
use App\Models\Examen;

/**
 * Datos de los componentes propios de la plantilla (HC-F3-03) que no van en examenes.respuestas: el audiómetro
 * (examenes.equipo_id) y los umbrales (audiometria_umbrales). Hace con ellos lo mismo que RevisionRespuestas con
 * los campos: separa lo que se puede guardar, dice qué falta para cerrar y lo guarda. Solo mira los componentes
 * que tiene la plantilla del examen.
 *
 * @phpstan-import-type Umbrales from UmbralesHistoria
 *
 * @phpstan-type Datos array{equipo_id?: int|null, umbrales?: Umbrales}
 */
final class WidgetsHistoria
{
    /**
     * @param  array<array-key, mixed>  $widgets  ['equipo_id' => ..., 'umbrales' => celdas de la pantalla]
     * @return array{0: Datos, 1: array<string, list<string>>} Lo válido y los errores ("equipo_id", "umbrales.derecho.250")
     */
    public static function validar(Plantilla $plantilla, Examen $examen, array $widgets, Parametros $p): array
    {
        $validos = [];
        $errores = [];

        if ($plantilla->tiene(Widget::Equipo)) {
            $id = filter_var($widgets['equipo_id'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);

            // Uno activo, o el que ya tenía aunque lo hayan desactivado después.
            if ($id === null || $id === $examen->equipo_id || Equipo::activos()->whereKey($id)->exists()) {
                $validos['equipo_id'] = $id;
            } else {
                $validos['equipo_id'] = $examen->equipo_id;
                $errores['equipo_id'] = ['Ese audiómetro ya no está disponible. Elija otro.'];
            }
        }

        if ($plantilla->tiene(Widget::Umbrales)) {
            [$validos['umbrales'], $erroresUmbrales] = UmbralesHistoria::validar((array) ($widgets['umbrales'] ?? []), $p);
            $errores += $erroresUmbrales;
        }

        return [$validos, $errores];
    }

    /**
     * Lo que falta para cerrar.
     *
     * @param  Datos  $validos
     * @return array<string, list<string>>
     */
    public static function faltantes(Plantilla $plantilla, array $validos, Parametros $p): array
    {
        $faltan = [];

        if ($plantilla->tiene(Widget::Equipo) && ($validos['equipo_id'] ?? null) === null) {
            $faltan['equipo_id'] = ['Falta elegir el audiómetro.'];
        }

        if ($plantilla->tiene(Widget::Umbrales)) {
            $faltan += UmbralesHistoria::faltantes($validos['umbrales'] ?? [], $p);
        }

        return $faltan;
    }

    /**
     * Guarda los datos en el examen bloqueado. Devuelve si cambió algo; el examen se guarda después, con su revisión.
     *
     * @param  Datos  $validos
     */
    public static function guardar(Examen $examen, array $validos): bool
    {
        $cambio = false;

        if (array_key_exists('equipo_id', $validos) && $validos['equipo_id'] !== $examen->equipo_id) {
            $examen->equipo_id = $validos['equipo_id'];
            $cambio = true;
        }

        if (array_key_exists('umbrales', $validos)) {
            $cambio = UmbralesHistoria::guardar($examen, $validos['umbrales']) || $cambio;
        }

        return $cambio;
    }

    /**
     * Los errores agrupados por la sección donde va cada componente, para la lista de pendientes.
     *
     * @param  array<string, list<string>>  $errores
     * @return array<string, array<string, string>>
     */
    public static function pendientes(Plantilla $plantilla, array $errores): array
    {
        $pendientes = [];

        foreach ($errores as $clave => $mensajes) {
            $widget = str_starts_with($clave, 'umbrales.') ? Widget::Umbrales : Widget::Equipo;
            $pendientes[$plantilla->widgets[$widget->value]][$clave] = $mensajes[0];
        }

        return $pendientes;
    }
}
