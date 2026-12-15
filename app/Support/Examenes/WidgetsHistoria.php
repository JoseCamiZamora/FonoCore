<?php

namespace App\Support\Examenes;

use App\Domain\Audiometria\Parametros;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\Widget;
use App\Models\Equipo;
use App\Models\Examen;

/**
 * Datos de los componentes propios de la plantilla (HC-F3-03) que no van en examenes.respuestas: el audiómetro
 * (examenes.equipo_id), los umbrales (audiometria_umbrales), los diagnósticos y las recomendaciones (HC-F3-04), el
 * VHI-10 y las remisiones (HC-F4-01).
 * Hace con ellos lo mismo que RevisionRespuestas con
 * los campos: separa lo que se puede guardar, dice qué falta para cerrar y lo guarda. Solo mira los componentes
 * que tiene la plantilla del examen.
 *
 * @phpstan-import-type Umbrales from UmbralesHistoria
 * @phpstan-import-type Fila from DiagnosticosHistoria
 * @phpstan-import-type Fila from RemisionesHistoria as FilaRemision
 *
 * @phpstan-type Datos array{equipo_id?: int|null, umbrales?: Umbrales, diagnosticos?: array<int, Fila>, recomendaciones?: list<int>, vhi10?: array<int, int>, remisiones?: array<int, FilaRemision>}
 */
final class WidgetsHistoria
{
    /**
     * @param  array<array-key, mixed>  $widgets  ['equipo_id' => ..., 'umbrales' => ..., 'diagnosticos' => ..., 'recomendaciones' => ..., 'vhi10' => ..., 'remisiones' => ...]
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

        if ($plantilla->tiene(Widget::Diagnostico)) {
            [$validos['diagnosticos'], $erroresDiagnosticos] = DiagnosticosHistoria::validar((array) ($widgets['diagnosticos'] ?? []), $examen);
            $errores += $erroresDiagnosticos;
        }

        if ($plantilla->tiene(Widget::Recomendaciones)) {
            [$validos['recomendaciones'], $erroresRecomendaciones] = RecomendacionesHistoria::validar((array) ($widgets['recomendaciones'] ?? []), $examen);
            $errores += $erroresRecomendaciones;
        }

        if ($plantilla->tiene(Widget::Vhi10)) {
            [$validos['vhi10'], $erroresVhi10] = Vhi10Historia::validar((array) ($widgets['vhi10'] ?? []));
            $errores += $erroresVhi10;
        }

        if ($plantilla->tiene(Widget::Remisiones)) {
            [$validos['remisiones'], $erroresRemisiones] = RemisionesHistoria::validar((array) ($widgets['remisiones'] ?? []), $examen);
            $errores += $erroresRemisiones;
        }

        return [$validos, $errores];
    }

    /**
     * Lo que falta para cerrar.
     *
     * @param  Datos  $validos
     * @return array<string, list<string>>
     */
    public static function faltantes(Plantilla $plantilla, array $validos, Parametros $p, Examen $examen): array
    {
        $faltan = [];

        if ($plantilla->tiene(Widget::Equipo) && ($validos['equipo_id'] ?? null) === null) {
            $faltan['equipo_id'] = ['Falta elegir el audiómetro.'];
        }

        if ($plantilla->tiene(Widget::Umbrales)) {
            $faltan += UmbralesHistoria::faltantes($validos['umbrales'] ?? [], $p);
        }

        if ($plantilla->tiene(Widget::Diagnostico)) {
            $faltan += DiagnosticosHistoria::faltantes($validos['diagnosticos'] ?? [], $examen);
        }

        if ($plantilla->tiene(Widget::Vhi10)) {
            $faltan += Vhi10Historia::faltantes($validos['vhi10'] ?? []);
        }

        if ($plantilla->tiene(Widget::Remisiones)) {
            $faltan += RemisionesHistoria::faltantes($validos['remisiones'] ?? []);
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

        if (array_key_exists('diagnosticos', $validos)) {
            $cambio = DiagnosticosHistoria::guardar($examen, $validos['diagnosticos']) || $cambio;
        }

        if (array_key_exists('recomendaciones', $validos)) {
            $cambio = RecomendacionesHistoria::guardar($examen, $validos['recomendaciones']) || $cambio;
        }

        if (array_key_exists('vhi10', $validos)) {
            $cambio = Vhi10Historia::guardar($examen, $validos['vhi10']) || $cambio;
        }

        if (array_key_exists('remisiones', $validos)) {
            $cambio = RemisionesHistoria::guardar($examen, $validos['remisiones']) || $cambio;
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
            $widget = self::widgetDe($clave);
            $pendientes[$plantilla->widgets[$widget->value]][$clave] = $mensajes[0];
        }

        return $pendientes;
    }

    /** El componente al que pertenece una clave de error. */
    public static function widgetDe(string $clave): Widget
    {
        return match (explode('.', $clave)[0]) {
            'umbrales' => Widget::Umbrales,
            'diagnosticos' => Widget::Diagnostico,
            'recomendaciones' => Widget::Recomendaciones,
            'vhi10' => Widget::Vhi10,
            'remisiones' => Widget::Remisiones,
            default => Widget::Equipo,
        };
    }

    /** La clave es de un componente propio y no de un campo de la plantilla. */
    public static function esPropia(string $clave): bool
    {
        return $clave === 'equipo_id' || in_array(explode('.', $clave)[0], ['umbrales', 'diagnosticos', 'recomendaciones', 'vhi10', 'remisiones'], true);
    }
}
