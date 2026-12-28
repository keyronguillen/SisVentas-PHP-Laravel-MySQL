<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'administrador';
    case Seller = 'vendedor';
    case Warehouse = 'almacen';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Seller => 'Vendedor',
            self::Warehouse => 'Almacén',
        };
    }

    public function allows(Permission $permission): bool
    {
        return match ($this) {
            self::Admin => true,
            self::Seller => $permission === Permission::ManageSales,
            self::Warehouse => in_array($permission, [Permission::ManageCatalog, Permission::ManagePurchases], true),
        };
    }
}
