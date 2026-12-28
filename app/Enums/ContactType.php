<?php

namespace App\Enums;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Supplier;

/**
 * Clientes y proveedores comparten pantalla; aquí está lo que los diferencia.
 */
enum ContactType: string
{
    case Customer = 'customer';
    case Supplier = 'supplier';

    /**
     * @return class-string<Contact>
     */
    public function model(): string
    {
        return match ($this) {
            self::Customer => Customer::class,
            self::Supplier => Supplier::class,
        };
    }

    public function permission(): Permission
    {
        return match ($this) {
            self::Customer => Permission::ManageSales,
            self::Supplier => Permission::ManagePurchases,
        };
    }

    public function singular(): string
    {
        return match ($this) {
            self::Customer => 'cliente',
            self::Supplier => 'proveedor',
        };
    }

    public function plural(): string
    {
        return match ($this) {
            self::Customer => 'clientes',
            self::Supplier => 'proveedores',
        };
    }
}
