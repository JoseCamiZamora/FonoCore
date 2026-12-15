<?php

return [

    /*
    | Certificados marcados «Sin validez» (HC-F5-02): la empresa no los ve. Fuera de producción sí, con su marca, para
    | poder probar el portal mientras la profesional aprueba las plantillas.
    */
    'mostrar_sin_validez' => env('PORTAL_MOSTRAR_SIN_VALIDEZ', env('APP_ENV') !== 'production'),

    // Búsquedas por minuto de cada usuario: frena a quien pruebe documentos al azar.
    'busquedas_por_minuto' => 30,

    // «Descargar varios» (HC-F5-04): periodo más largo y certificados por ZIP, para que la descarga no se corte.
    'meses_por_descarga' => 3,
    'certificados_por_descarga' => 300,

];
