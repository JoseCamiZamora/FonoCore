<?php

/*
| Datos de la IPS que encabezan la historia y el certificado (HC-F5-01). Se escriben en el .env de cada entorno.
| Mientras falte alguno de los obligatorios, los PDF salen marcados «Sin validez», y en producción no se generan.
*/

return [

    'razon_social' => env('IPS_RAZON_SOCIAL'),
    'nit' => env('IPS_NIT'),
    'codigo_habilitacion' => env('IPS_CODIGO_HABILITACION'),
    'direccion' => env('IPS_DIRECCION'),
    'telefono' => env('IPS_TELEFONO'),

    // Opcional.
    'correo' => env('IPS_CORREO'),

    // PNG o JPG. Basta con dejar el archivo en esta ruta; sin él, el encabezado sale sin logo.
    'logo' => env('IPS_LOGO', resource_path('ips/logo.png')),

];
