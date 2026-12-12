<?php

/*
| Consentimiento informado y autorización de tratamiento de datos (HC-F1-06; plan §4 y §7).
*/

return [

    /*
    | Textos legales versionados. Cada versión es un archivo resources/textos-legales/{tipo}/v{n}.md que
    | TextosLegalesSeeder publica en la tabla textos_legales. Una versión publicada no cambia: un cambio es
    | un archivo nuevo (v2, v3...). Se firma siempre la última versión publicada de cada tipo.
    */
    'carpeta_textos' => resource_path('textos-legales'),

    /*
    | Un texto marcado como borrador (sin aprobación legal) solo se puede firmar fuera de producción
    | (decisión del 11 de diciembre de 2026): así nadie firma por error un texto de prueba.
    */
    'permitir_borrador' => env('CONSENTIMIENTOS_PERMITIR_BORRADOR', env('APP_ENV') !== 'production'),

    // Firma: imagen PNG dibujada en pantalla, en el disco privado de archivos del paciente.
    'carpeta_firmas' => 'consentimientos/firmas',
    'firma_max_kb' => 512,

];
