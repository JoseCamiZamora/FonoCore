<?php

/*
| Parámetros clínicos y de atención (CLAUDE.md, regla 7: nada quemado en el código). Los puntos de corte de
| audiometría y voz se agregan en F3 y F4.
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

    // Semanas que se pueden publicar de una vez con «Repetir cada semana».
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

    // Cada cuántos segundos se guarda sola una historia abierta, si tiene cambios.
    'guardado_automatico_segundos' => 30,

];
