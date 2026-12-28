<?php

use App\Enums\Permission;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('usuarios', 'pages::users.index')
        ->middleware('can:'.Permission::ManageUsers->value)
        ->name('users.index');
});

require __DIR__.'/settings.php';
