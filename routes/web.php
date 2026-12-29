<?php

use App\Enums\ContactType;
use App\Enums\Permission;
use App\Models\CashSession;
use App\Models\Document;
use App\Models\Payment;
use App\Models\ProductPhoto;
use App\Models\Sale;
use App\Support\Pdf;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // La ven todos los roles: aparece en artículos, compras y ventas.
    Route::get('articulos/{photo}/foto', fn (ProductPhoto $photo) => response($photo->data, headers: [
        'Content-Type' => 'image/webp',
        'Cache-Control' => 'private, max-age=31536000, immutable',
        'X-Content-Type-Options' => 'nosniff',
    ]))->whereNumber('photo')->name('products.photo');

    Route::middleware('can:'.Permission::ManageCatalog->value)->group(function () {
        Route::livewire('categorias', 'pages::categories.index')->name('categories.index');
        Route::livewire('articulos', 'pages::products.index')->name('products.index');
        Route::livewire('articulos/etiquetas', 'pages::products.labels')->name('products.labels');
    });

    Route::middleware('can:'.Permission::ManageSales->value)->group(function () {
        Route::livewire('ventas', 'pages::sales.index')->name('sales.index');
        Route::livewire('ventas/nueva', 'pages::sales.create')->name('sales.create');
        Route::livewire('caja', 'pages::cash.index')->name('cash.index');
        Route::livewire('caja/{session}', 'pages::cash.show')->whereNumber('session')->name('cash.show');
        Route::get('caja/{session}/resumen', fn (CashSession $session) => view('cash.receipt', ['session' => $session]))
            ->whereNumber('session')->name('cash.receipt');
        Route::livewire('por-cobrar', 'pages::receivables.index')->name('receivables.index');
        Route::get('pagos/{payment}/recibo', fn (Payment $payment) => view('payments.receipt', ['payment' => $payment]))
            ->whereNumber('payment')->name('payments.receipt');
        Route::livewire('ventas/{sale}', 'pages::sales.show')->whereNumber('sale')->name('sales.show');
        Route::livewire('ventas/{sale}/nota', 'pages::sales.note')->whereNumber('sale')
            ->middleware('can:'.Permission::CancelSales->value)->name('sales.note');

        $receipt = fn (Document $document) => view('documents.receipt', ['document' => $document]);
        $pdf = fn (Document $document, string $name) => response(
            Pdf::render('documents.pdf', ['document' => $document], config()->string('sisventas.paper')),
            headers: ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$name}.pdf\""],
        );

        Route::get('ventas/{sale}/comprobante', fn (Sale $sale) => $receipt($sale->document()))->whereNumber('sale')->name('sales.receipt');
        Route::get('ventas/{sale}/pdf', fn (Sale $sale) => $pdf($sale->document(), "venta-{$sale->id}"))->whereNumber('sale')->name('sales.pdf');
        Route::get('documentos/{document}/comprobante', $receipt)->whereNumber('document')->name('documents.receipt');
        Route::get('documentos/{document}/pdf', fn (Document $document) => $pdf($document, "documento-{$document->id}"))->whereNumber('document')->name('documents.pdf');
    });

    Route::middleware('can:'.Permission::ManagePurchases->value)->group(function () {
        Route::livewire('compras', 'pages::purchases.index')->name('purchases.index');
        Route::livewire('compras/nueva', 'pages::purchases.create')->name('purchases.create');
        Route::livewire('por-pagar', 'pages::payables.index')->name('payables.index');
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

    Route::livewire('ajustes', 'pages::business.edit')
        ->middleware('can:'.Permission::ManageSettings->value)
        ->name('business.edit');
});

require __DIR__.'/settings.php';
