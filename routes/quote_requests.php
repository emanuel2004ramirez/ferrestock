<?php

use App\Http\Controllers\QuoteRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('solicitudes')->name('quote-requests.')->controller(QuoteRequestController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('{quoteRequest}', 'show')->whereNumber('quoteRequest')->name('show');
    Route::post('{quoteRequest}/cotizar', 'quote')->whereNumber('quoteRequest')->name('quote');
    Route::post('{quoteRequest}/descartar', 'dismiss')->whereNumber('quoteRequest')->name('dismiss');
});
