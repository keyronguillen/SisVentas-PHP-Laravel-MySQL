<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Administrador inicial
    |--------------------------------------------------------------------------
    |
    | El registro público está desactivado. Estos datos crean el primer usuario
    | al ejecutar los seeders; sin contraseña, se genera una aleatoria.
    |
    */

    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrador'),
        'email' => env('ADMIN_EMAIL', 'admin@sisventas.test'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Datos que dependen del país
    |--------------------------------------------------------------------------
    |
    | La moneda usa el código ISO 4217. Las claves de los documentos se guardan
    | en la base de datos: cambia los nombres, pero no las claves ya usadas.
    |
    */

    'currency' => env('SISVENTAS_CURRENCY', 'USD'),

    'document_types' => [
        'identity' => 'Documento de identidad',
        'tax_id' => 'Identificación fiscal',
        'passport' => 'Pasaporte',
    ],

];
