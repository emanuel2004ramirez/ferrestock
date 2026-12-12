<?php

use App\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::prefix('ventas')->name('sales.')->controller(SaleController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('{sale}', 'show')->whereNumber('sale')->name('show');
    Route::post('{sale}/reasignaciones', 'reassign')->whereNumber('sale')->name('reassign');
    Route::post('{sale}/cancelaciones', 'cancelPending')->whereNumber('sale')->name('cancel-pending');
    Route::post('{sale}/anular', 'void')->whereNumber('sale')->name('void');
    Route::post('{sale}/devoluciones', 'returnGoods')->whereNumber('sale')->name('return');
});
