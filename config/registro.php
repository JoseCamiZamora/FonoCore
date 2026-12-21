<?php

/*
| Parámetros del registro de pacientes (HC-F1-01; plan §4.2). Los códigos son los de la tabla de
| referencia TipoIdPISIS de SISPRO (catálogo tipos_documento).
*/

return [

    /*
    | Documentos expedidos en Colombia. Con ellos la nacionalidad es colombiana y el formulario no pregunta
    | el país (decisión del 10 de diciembre de 2026). Con cualquier otro tipo (cédula de extranjería,
    | pasaporte, permisos de permanencia, documento extranjero, salvoconducto o "sin identificación")
    | se pide la nacionalidad.
    | CC cédula de ciudadanía, TI tarjeta de identidad, RC registro civil, CN certificado de nacido vivo
    | (NV, el mismo certificado repetido en la tabla de SISPRO, quedó inactivo el 18 dic 2026).
    */
    'documentos_colombianos' => ['CC', 'TI', 'RC', 'CN'],

    /*
    | Tipos de la tabla oficial que no identifican a una persona y no se ofrecen al registrar pacientes.
    | NI = NIT.
    */
    'documentos_no_paciente' => ['NI'],

    /* Nacionalidad que se asigna cuando el documento es colombiano: código ISO 3166 numérico de la tabla Pais de SISPRO. */
    'pais_colombia' => '170',

    /*
    | Pacientes (HC-F1-04). Foto y certificado de discapacidad van a un disco privado (nunca público)
    | y se sirven por ruta protegida con PacientePolicy.
    */
    'disco_archivos' => env('PACIENTES_DISCO_ARCHIVOS', 'local'),
    'carpeta_fotos' => 'pacientes/fotos',
    'carpeta_certificados' => 'pacientes/certificados',

    // Foto: archivo que se acepta y cómo se comprime al guardar (JPG, lado más largo en píxeles, calidad 0-100).
    'foto_formatos' => ['jpg', 'jpeg', 'png'],
    'foto_max_kb' => 10240,
    'foto_lado_maximo' => 800,
    'foto_calidad_jpg' => 80,

    // Certificado de discapacidad: PDF o imagen, sin comprimir.
    'certificado_formatos' => ['pdf', 'jpg', 'jpeg', 'png'],
    'certificado_max_kb' => 5120,

    // Listado y buscadores de pacientes.
    'pacientes_por_pagina' => 25,
    'resultados_buscador' => 10,

    // Buscador de la barra superior (decisión del 21 dic 2026): desde cuántas letras o dígitos busca y cuántos muestra.
    'buscador' => [
        'minimo_letras' => 3,
        'minimo_digitos' => 5,
        'maximo_resultados' => 8,
    ],

    // Perfil del paciente: renglones del historial que se ven antes de «Ver más».
    'perfil' => [
        'eventos_por_pagina' => 15,
    ],

    /*
    | Importación de pacientes por Excel (HC-F1-07). El archivo va al disco privado mientras se procesa
    | y se borra al terminar.
    */
    'carpeta_importaciones' => 'pacientes/importaciones',
    'importacion_max_kb' => 5120,
    'importacion_max_filas' => 2000,

];
