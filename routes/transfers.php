<?php

use App\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;

Route::prefix('traslados')->name('transfers.')->controller(TransferController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{transfer}', 'show')->whereNumber('transfer')->name('show');
    Route::post('{transfer}/preparar', 'prepare')->whereNumber('transfer')->name('prepare');
    Route::post('{transfer}/despachar', 'ship')->whereNumber('transfer')->name('ship');
    Route::post('{transfer}/recepciones', 'receive')->whereNumber('transfer')->name('receive');
    Route::post('{transfer}/diferencias', 'difference')->whereNumber('transfer')->name('difference');
    Route::post('{transfer}/cancelar', 'cancel')->whereNumber('transfer')->name('cancel');
});
