<?php

use App\Http\Controllers\DisplayController;
use Illuminate\Support\Facades\Route;

Route::prefix('pantalla')->name('display.')->controller(DisplayController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('{location}', 'show')->whereNumber('location')->name('show');
});
