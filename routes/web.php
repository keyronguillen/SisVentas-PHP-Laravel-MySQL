<?php

use App\Enums\ContactType;
use App\Enums\Permission;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::middleware('can:'.Permission::ManageCatalog->value)->group(function () {
        Route::livewire('categorias', 'pages::categories.index')->name('categories.index');
        Route::livewire('articulos', 'pages::products.index')->name('products.index');
    });

    Route::middleware('can:'.Permission::ManagePurchases->value)->group(function () {
        Route::livewire('compras', 'pages::purchases.index')->name('purchases.index');
        Route::livewire('compras/nueva', 'pages::purchases.create')->name('purchases.create');
        Route::livewire('compras/{purchase}', 'pages::purchases.show')->whereNumber('purchase')->name('purchases.show');
    });

    foreach (ContactType::cases() as $type) {
        Route::livewire($type->plural(), 'pages::contacts.index')
            ->defaults('contactType', $type->value)
            ->middleware('can:'.$type->permission()->value)
            ->name($type->value.'s.index');
    }

    Route::livewire('usuarios', 'pages::users.index')
        ->middleware('can:'.Permission::ManageUsers->value)
        ->name('users.index');
});

require __DIR__.'/settings.php';
