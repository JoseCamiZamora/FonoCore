<?php

/*
| Datos profesionales que firman la historia clínica (HC-F1-03).
*/

return [
    // Disco privado donde se guardan las firmas (nunca público) y carpeta dentro de él.
    'disco_firmas' => env('PROFESIONALES_DISCO_FIRMAS', 'local'),
    'carpeta_firmas' => 'firmas',

    // Especialidad que se propone al registrar una profesional nueva (editable en el formulario).
    'especialidad_por_defecto' => 'Fonoaudiología',

    // Imagen de la firma: formatos y tamaño máximo en kilobytes.
    'firma_formatos' => ['png', 'jpg', 'jpeg'],
    'firma_max_kb' => 1024,
];
