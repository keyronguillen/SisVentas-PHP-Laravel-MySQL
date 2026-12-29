<?php

/*
|--------------------------------------------------------------------------
| Reglas fiscales por país
|--------------------------------------------------------------------------
|
| El país se elige en la pantalla Ajustes. Los que no aparecen aquí funcionan
| sin reglas propias: listas generales de config/sisventas.php y sin validar
| el formato de los códigos. Las claves se guardan en la base de datos.
|
| Costa Rica: "Anexos y Estructuras" versión 4.4 de la Dirección General de
| Tributación, notas 4, 6, 8.1 y 15.
|
*/

return [

    'countries' => [

        'CR' => [
            'name' => 'Costa Rica',

            // Los números se guardan en mayúsculas, sin guiones ni espacios.
            'document_types' => [
                'identity' => 'Cédula física',
                'tax_id' => 'Cédula jurídica',
                'dimex' => 'DIMEX',
                'nite' => 'NITE',
                'passport' => 'Documento extranjero',
            ],
            'document_formats' => [
                'identity' => ['/^[1-9]\d{8}$/', 'La cédula física tiene 9 dígitos y no empieza por cero.'],
                // El Registro Nacional prevé cédulas como 3-101-A00001.
                'tax_id' => ['/^\d[A-Z\d]{9}$/', 'La cédula jurídica tiene 10 caracteres, por ejemplo 3101123456.'],
                'dimex' => ['/^[1-9]\d{10,11}$/', 'El DIMEX tiene 11 o 12 dígitos y no empieza por cero.'],
                'nite' => ['/^\d{10}$/', 'El NITE tiene 10 dígitos.'],
                'passport' => ['/^[A-Z\d]{1,20}$/', 'Usa hasta 20 letras y números.'],
            ],

            // Tarifas del IVA. Las transitorias solo existen para notas de crédito y débito.
            'taxes' => [
                '08' => ['Tarifa general 13 %', '13.00'],
                '04' => ['Tarifa reducida 4 %', '4.00'],
                '03' => ['Tarifa reducida 2 %', '2.00'],
                '02' => ['Tarifa reducida 1 %', '1.00'],
                '09' => ['Tarifa reducida 0,5 %', '0.50'],
                '10' => ['Exento', '0.00'],
                '01' => ['Tarifa 0 % (artículo 32 del reglamento)', '0.00'],
                '11' => ['Tarifa 0 % sin derecho a crédito', '0.00'],
            ],

            'payment_methods' => [
                'cash' => 'Efectivo',
                'card' => 'Tarjeta',
                'sinpe' => 'SINPE Móvil',
                'transfer' => 'Transferencia o depósito',
                'cheque' => 'Cheque',
                'platform' => 'Plataforma digital',
                'third_party' => 'Recaudado por terceros',
                'other' => 'Otro',
            ],

            'fiscal_code' => ['Código CABYS', '/^\d{13}$/', 'El código CABYS tiene 13 dígitos.'],
            'economic_activity' => ['/^\d{4}(\d{2}|\.\d)$/', 'Escribe los 6 caracteres del código, por ejemplo 4711.0.'],
            // Provincia (1), cantón (2) y distrito (2).
            'postal_code' => ['/^[1-7]\d{4}$/', 'Son 5 dígitos: provincia, cantón y distrito.'],
        ],

    ],

];
