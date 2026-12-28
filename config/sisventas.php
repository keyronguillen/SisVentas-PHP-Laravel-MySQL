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
    | La moneda usa el código ISO 4217. Las claves de las listas se guardan
    | en la base de datos: cambia los nombres, pero no las claves ya usadas.
    |
    */

    // Nombre que aparece en los comprobantes.
    'business_name' => env('SISVENTAS_BUSINESS_NAME', env('APP_NAME', 'SisVentas')),

    // Zona horaria para mostrar fechas. La base de datos siempre guarda UTC.
    'timezone' => env('SISVENTAS_TIMEZONE', 'UTC'),

    // Porcentaje de impuesto. Fijo en las ventas; en cada compra se puede cambiar.
    'tax_rate' => env('SISVENTAS_TAX_RATE', '0'),

    // Papel de los comprobantes en PDF: letter (carta) o a4.
    'paper' => env('SISVENTAS_PAPER', 'letter'),

    // El panel avisa de los artículos con estas unidades o menos.
    'low_stock' => env('SISVENTAS_LOW_STOCK', 5),

    'receipt_types' => [
        'invoice' => 'Factura',
        'receipt' => 'Recibo',
        'ticket' => 'Tiquete',
    ],

    'currency' => env('SISVENTAS_CURRENCY', 'USD'),

    'document_types' => [
        'identity' => 'Documento de identidad',
        'tax_id' => 'Identificación fiscal',
        'passport' => 'Pasaporte',
    ],

];
