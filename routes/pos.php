<?php

use App\Http\Controllers\PosController;
use Illuminate\Support\Facades\Route;

Route::prefix('pos')->name('pos.')->controller(PosController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'save')->name('store');
    Route::put('{sale}', 'save')->whereNumber('sale')->name('update');
    Route::post('{sale}/confirmar', 'charge')->whereNumber('sale')->name('confirm');
    Route::post('cotizaciones/{quote}/convertir', 'charge')->whereNumber('quote')->name('convert');
});
