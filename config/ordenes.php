<?php

/*
| Parámetros de las órdenes (HC-F1-05; plan §4 y §5 Módulo 1).
*/

return [

    /*
    | Énfasis de cada examen, por código del catálogo tipos_examen → código del catálogo enfasis.
    | El énfasis va por examen y no por orden, porque una orden puede llevar Tamiz y Voz
    | (decisión del 11 de diciembre de 2026). Un tipo de examen sin énfasis aquí no se puede pedir.
    */
    'enfasis_por_examen' => [
        'tamiz' => 'sistema_auditivo',
        'voz' => 'sistema_fonatorio',
    ],

    /*
    | Edad desde la que no se exige acompañante. Por debajo de ella el paciente es menor de edad a la
    | fecha de la orden y el acompañante es obligatorio (plan §4.2).
    */
    'mayoria_de_edad' => 18,

    // Dígitos con que se muestra el consecutivo (000124). El número se guarda como entero.
    'digitos_consecutivo' => 6,

];
