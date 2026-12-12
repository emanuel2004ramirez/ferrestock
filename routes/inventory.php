<?php

use App\Http\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;

Route::controller(InventoryController::class)->prefix('inventario')->group(function (): void {
    Route::get('/', 'index')->name('inventory.index');
    Route::get('/movimientos', 'index')->name('inventory.movements');
    Route::post('/ajustes', 'store')->name('inventory.adjust');
    Route::put('/minimo', 'store')->name('inventory.minimum');
});
