<?php

use App\Http\Controllers\DispatchController;
use Illuminate\Support\Facades\Route;

Route::prefix('despachos')->name('dispatches.')->controller(DispatchController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('{dispatch}/preparar', 'start')->whereNumber('dispatch')->name('start');
    Route::post('{dispatch}/listo', 'ready')->whereNumber('dispatch')->name('ready');
    Route::post('{dispatch}/entregas', 'deliver')->whereNumber('dispatch')->name('deliver');
});
