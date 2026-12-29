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
    | Los valores con env() son los iniciales. Mandan los que el administrador
    | guarde en la pantalla Ajustes.
    |
    */

    // País con reglas fiscales propias en config/fiscal.php, o vacío.
    'country' => env('SISVENTAS_COUNTRY', ''),

    // Datos del negocio como emisor. Se rellenan en la pantalla Ajustes.
    'legal_name' => '',
    'document_type' => '',
    'document_number' => '',
    'economic_activity' => '',
    'postal_code' => '',
    'address' => '',
    'phone' => '',
    'email' => '',

    // Sucursal y caja con las que se numeran los comprobantes.
    'branch' => '1',
    'terminal' => '1',

    // Nombre que aparece en los comprobantes.
    'business_name' => env('SISVENTAS_BUSINESS_NAME', env('APP_NAME', 'SisVentas')),

    // Zona horaria para mostrar fechas. La base de datos siempre guarda UTC.
    'timezone' => env('SISVENTAS_TIMEZONE', 'UTC'),

    // Impuesto general. Cada artículo puede tener otro; en cada compra se puede cambiar.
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

    'note_types' => [
        'credit_note' => 'Nota de crédito',
        'debit_note' => 'Nota de débito',
    ],

    'currency' => env('SISVENTAS_CURRENCY', 'USD'),

    // Opciones de la pantalla Ajustes. Los importes se calculan siempre con dos decimales.
    'currencies' => [
        'ARS' => 'Peso argentino',
        'BOB' => 'Boliviano',
        'BRL' => 'Real brasileño',
        'COP' => 'Peso colombiano',
        'CRC' => 'Colón costarricense',
        'CUP' => 'Peso cubano',
        'DOP' => 'Peso dominicano',
        'USD' => 'Dólar estadounidense',
        'EUR' => 'Euro',
        'GTQ' => 'Quetzal guatemalteco',
        'HNL' => 'Lempira hondureño',
        'MXN' => 'Peso mexicano',
        'NIO' => 'Córdoba nicaragüense',
        'PAB' => 'Balboa panameño',
        'PEN' => 'Sol peruano',
        'UYU' => 'Peso uruguayo',
        'VES' => 'Bolívar venezolano',
    ],

    'document_types' => [
        'identity' => 'Documento de identidad',
        'tax_id' => 'Identificación fiscal',
        'passport' => 'Pasaporte',
    ],

    // Plazo que se propone en las ventas y compras a crédito.
    'credit_days' => 30,

    'payment_methods' => [
        'cash' => 'Efectivo',
        'card' => 'Tarjeta',
        'transfer' => 'Transferencia o depósito',
        'cheque' => 'Cheque',
        'platform' => 'Plataforma digital',
        'other' => 'Otro',
    ],

    'units' => [
        'unit' => 'Unidad',
        'kg' => 'Kilogramo',
        'g' => 'Gramo',
        'l' => 'Litro',
        'ml' => 'Mililitro',
        'm' => 'Metro',
    ],

];
