<?php

use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('reportes')->name('reports.')->controller(ReportController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('ventas', 'sales')->name('sales');
    Route::get('productos-mas-vendidos', 'topProducts')->name('top-products');
    Route::get('existencias', 'stock')->name('stock');
});
