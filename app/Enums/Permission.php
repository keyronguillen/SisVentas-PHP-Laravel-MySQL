<?php

namespace App\Enums;

/**
 * Cada permiso se registra como Gate en AppServiceProvider.
 */
enum Permission: string
{
    case ManageUsers = 'manage-users';
    case ManageCatalog = 'manage-catalog';
    case ManagePurchases = 'manage-purchases';
    case ManageSales = 'manage-sales';
    case CancelSales = 'cancel-sales';
    case ManageSettings = 'manage-settings';
}
