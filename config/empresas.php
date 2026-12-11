<?php

/*
| Parámetros del registro de empresas (HC-F1-02).
*/

return [
    // Dígitos del NIT, sin dígito de verificación. Persona jurídica: 9; persona natural: su cédula.
    'nit_min_digitos' => env('EMPRESAS_NIT_MIN_DIGITOS', 6),
    'nit_max_digitos' => env('EMPRESAS_NIT_MAX_DIGITOS', 15),

    // Resultados por página en el listado y en el buscador de la ventana rápida.
    'por_pagina' => 15,
    'resultados_buscador' => 8,
];
