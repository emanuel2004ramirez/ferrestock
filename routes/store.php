<?php

use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

// Rutas públicas: no requieren sesión iniciada.
Route::get('/cotizacion/{quote}', [StoreController::class, 'quotation'])
    ->whereNumber('quote')
    ->middleware(['signed', 'throttle:60,1,quotation'])
    ->name('store.quotation');

Route::prefix('catalogo')->name('store.')->controller(StoreController::class)->middleware('throttle:120,1,store')->group(function (): void {
    Route::get('/', 'catalog')->name('catalog');
    Route::get('lista', 'list')->name('list');
    Route::post('lista', 'add')->name('add');
    Route::patch('lista', 'update')->name('update');
    Route::delete('lista/{product}', 'remove')->whereNumber('product')->name('remove');
    Route::post('solicitud', 'submit')->middleware('throttle:5,1,store-request')->name('submit');
    Route::get('enviada', 'sent')->name('sent');
});
