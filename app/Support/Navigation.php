<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;

/**
 * Módulos del sistema. Los muestra el menú lateral.
 */
class Navigation
{
    /**
     * @return list<array{label: string, route: string, icon: string}>
     */
    public static function for(User $user): array
    {
        $modules = [
            ['Ventas', 'sales.index', 'banknotes', Permission::ManageSales],
            ['Por cobrar', 'receivables.index', 'wallet', Permission::ManageSales],
            ['Caja', 'cash.index', 'calculator', Permission::ManageSales],
            ['Compras', 'purchases.index', 'shopping-cart', Permission::ManagePurchases],
            ['Por pagar', 'payables.index', 'clipboard-document-list', Permission::ManagePurchases],
            ['Categorías', 'categories.index', 'tag', Permission::ManageCatalog],
            ['Artículos', 'products.index', 'cube', Permission::ManageCatalog],
            ['Proveedores', 'suppliers.index', 'truck', Permission::ManagePurchases],
            ['Clientes', 'customers.index', 'identification', Permission::ManageSales],
            ['Usuarios', 'users.index', 'users', Permission::ManageUsers],
            ['Ajustes', 'business.edit', 'cog-6-tooth', Permission::ManageSettings],
        ];

        $allowed = [];

        foreach ($modules as [$label, $route, $icon, $permission]) {
            if ($user->role->allows($permission)) {
                $allowed[] = compact('label', 'route', 'icon');
            }
        }

        return $allowed;
    }
}
