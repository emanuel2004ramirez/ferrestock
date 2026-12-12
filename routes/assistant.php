<?php

use App\Http\Controllers\AssistantController;
use Illuminate\Support\Facades\Route;

Route::prefix('asistente')->name('assistant.')->controller(AssistantController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('mensajes', 'message')->middleware('throttle:assistant')->name('message');
    Route::post('confirmar', 'confirm')->middleware('throttle:assistant')->name('confirm');
    Route::delete('/', 'reset')->name('reset');
});
