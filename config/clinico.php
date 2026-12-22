<?php

/*
| Parámetros clínicos y de atención (CLAUDE.md, regla 7: nada quemado en el código). Incluye los puntos
| de corte de audiometría (F3) y del VHI-10 (F4).
*/

return [

    /*
    | Agenda (HC-F2-01). Duración sugerida de cada cita y límites que se aceptan, en minutos.
    */
    'cita_minutos' => 40,
    'cita_minutos_minimo' => 10,
    'cita_minutos_maximo' => 240,

    /*
    | Días de atención, de 1 (lunes) a 7 (domingo): lunes a sábado (decisión del 14 de diciembre de 2026).
    */
    'dias_atencion' => [1, 2, 3, 4, 5, 6],

    // Semanas que se pueden publicar de una vez con «Repetir en otros días».
    'repeticion_max_semanas' => 26,

    /*
    | Pendientes (HC-F2-02): antigüedad máxima de la orden, en días. Las más viejas salen solas de esa pantalla
    | y siguen en el buscador (plan §4.3).
    */
    'pendientes_dias' => 180,

    // Filas por página en pendientes y en el buscador de órdenes.
    'ordenes_por_pagina' => 25,

    /*
    | Plantillas de examen (HC-F3-01): plantillas/{examen}/v{n}.json, que publica "php artisan plantillas:publicar".
    | Una marcada como borrador (sin aprobación de la profesional) no se puede usar en producción.
    */
    'carpeta_plantillas' => base_path('plantillas'),
    'permitir_plantilla_borrador' => env('PLANTILLAS_PERMITIR_BORRADOR', env('APP_ENV') !== 'production'),

    /*
    | Diagnósticos (HC-F3-04; Res. 1442 de 2024 y Res. 1657 de 2025): CIE-11 siempre; mientras dure la transición,
    | también CIE-10, y se exige para cerrar. Desde el día siguiente a esta fecha solo se pide CIE-11. La fecha es
    | provisional (decisión del 14 de diciembre de 2026): se confirma con el texto de la resolución.
    | diagnosticos_maximo: cuántos diagnósticos admite un examen.
    */
    'cie10_hasta' => env('CLINICO_CIE10_HASTA', '2027-08-31'),
    'diagnosticos_maximo' => 5,

    // Cada cuántos segundos se guarda sola una historia abierta, si tiene cambios.
    'guardado_automatico_segundos' => 30,

    /*
    | Audiometría (HC-F3-02; plan §3.7). Los lee App\Support\Examenes\ParametrosClinicos y los usan las clases de
    | app/Domain/Audiometria. Todo es sugerencia: la profesional confirma o cambia (CLAUDE.md, regla 7).
    |
    | ¡SIMULADOS! Los cortes marcados como simulados son de ejemplo (decisión del 15 de diciembre de 2026) mientras
    | la profesional entrega las reglas de GATISST, SAL, ELI y Larsen. Al recibirlas, cámbielos aquí, ponga
    | 'simulados' en false y reemplace los casos de tests/Fixtures/audiometria por los reales.
    */
    'audiometria' => [
        'simulados' => true,

        // Vía aérea que se mide en Tamiz, en Hz, y el rango de la tabla de umbrales.
        'frecuencias' => [250, 500, 1000, 2000, 3000, 4000, 6000, 8000],
        'db_minimo' => -10,
        'db_maximo' => 120,
        'paso_db' => 5,
        // Valor con que cuenta una "no respuesta" en los promedios (simulado).
        'db_no_respuesta' => 125,

        'frecuencias_pta' => [500, 1000, 2000, 3000],

        // SAL: promedio de 500, 1000 y 2000 Hz (simulado).
        'frecuencias_sal' => [500, 1000, 2000],
        'grados_sal' => [
            ['grado' => 'A', 'hasta' => 16, 'descripcion' => 'Normal'],
            ['grado' => 'B', 'hasta' => 30, 'descripcion' => 'Casi normal'],
            ['grado' => 'C', 'hasta' => 45, 'descripcion' => 'Hipoacusia leve'],
            ['grado' => 'D', 'hasta' => 60, 'descripcion' => 'Hipoacusia moderada'],
            ['grado' => 'E', 'hasta' => 90, 'descripcion' => 'Hipoacusia grave'],
            ['grado' => 'F', 'hasta' => null, 'descripcion' => 'Hipoacusia profunda'],
        ],

        // ELI: 4000 Hz menos la corrección por presbiacusia según sexo (código del catálogo de sexos) y edad (simulado).
        'frecuencia_eli' => 4000,
        'grados_eli' => [
            ['grado' => 'A', 'hasta' => 7, 'descripcion' => 'Normal excelente'],
            ['grado' => 'B', 'hasta' => 14, 'descripcion' => 'Bueno'],
            ['grado' => 'C', 'hasta' => 22, 'descripcion' => 'Normal'],
            ['grado' => 'D', 'hasta' => 29, 'descripcion' => 'Sospecha de hipoacusia por ruido'],
            ['grado' => 'E', 'hasta' => null, 'descripcion' => 'Indicio de hipoacusia por ruido'],
        ],
        'correccion_presbiacusia' => [
            'H' => [['desde' => 0, 'correccion' => 0], ['desde' => 30, 'correccion' => 3], ['desde' => 35, 'correccion' => 7], ['desde' => 40, 'correccion' => 11], ['desde' => 45, 'correccion' => 15], ['desde' => 50, 'correccion' => 20], ['desde' => 55, 'correccion' => 26], ['desde' => 60, 'correccion' => 32]],
            'M' => [['desde' => 0, 'correccion' => 0], ['desde' => 30, 'correccion' => 2], ['desde' => 35, 'correccion' => 4], ['desde' => 40, 'correccion' => 7], ['desde' => 45, 'correccion' => 10], ['desde' => 50, 'correccion' => 14], ['desde' => 55, 'correccion' => 19], ['desde' => 60, 'correccion' => 24]],
        ],

        // Un umbral mayor que este es un descenso (simulado).
        'limite_normal_db' => 25,

        // Larsen (simulado): grado I, solo la central; II, la central y una vecina; III, alguna conversacional.
        'larsen_frecuencia_central' => 4000,
        'larsen_frecuencias_vecinas' => [3000, 6000],
        'larsen_frecuencias_conversacionales' => [500, 1000, 2000],

        // GATISST (simulado): zona de lenguaje y promedio hasta el que aún es "funcional".
        'zona_lenguaje' => [500, 1000, 2000, 3000],
        'limite_funcional_pta_db' => 40,

        // Comparación con la base: 15 dB (plan §3.7) en estas frecuencias (simulado).
        'cambio_significativo_db' => 15,
        'frecuencias_comparacion' => [500, 1000, 2000, 3000, 4000, 6000],
    ],

    /*
    | VHI-10 (HC-F4-01; plan §3.7). Un total mayor que 'corte' se sugiere como "por encima del punto de corte".
    | ¡SIMULADO! El corte es provisional (decisión del 15 de diciembre de 2026) hasta que la profesional entregue el
    | suyo. Al recibirlo, cámbielo aquí, ponga 'simulados' en false y cargue los casos en tests/Fixtures/voz.
    */
    'vhi10' => [
        'simulados' => true,
        'corte' => 11,
    ],

];
