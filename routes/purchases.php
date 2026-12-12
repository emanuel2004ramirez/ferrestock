<?php

use App\Http\Controllers\PurchaseController;
use Illuminate\Support\Facades\Route;

Route::prefix('compras')->controller(PurchaseController::class)->group(function (): void {
    Route::get('/', 'index')->name('purchases.index');
    Route::post('/', 'save')->name('purchases.store');
    Route::get('{purchase}', 'show')->whereNumber('purchase')->name('purchases.show');
    Route::put('{purchase}', 'save')->whereNumber('purchase')->name('purchases.update');
    Route::post('{purchase}/aprobar', 'approve')->whereNumber('purchase')->name('purchases.approve');
    Route::post('{purchase}/recepciones', 'receive')->whereNumber('purchase')->name('purchases.receive');
    Route::post('{purchase}/cancelar', 'cancel')->whereNumber('purchase')->name('purchases.cancel');
    Route::post('{purchase}/recepciones/{receipt}/revertir', 'reverse')->whereNumber(['purchase', 'receipt'])->name('purchases.reverse');
});
