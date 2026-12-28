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

];
