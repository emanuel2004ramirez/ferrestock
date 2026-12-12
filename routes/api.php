<?php

use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [LoginController::class, 'store'])
    ->middleware('throttle:6,1,api-login');

Route::middleware(['auth:sanctum', 'throttle:60,1,api-auth'])->group(function () {
    Route::name('api.catalogs.')->group(function () {
        $api = true;
        require __DIR__.'/catalogs.php';
    });

    Route::get('/me', [LoginController::class, 'show']);
    Route::post('/logout', [LoginController::class, 'destroy']);

    Route::middleware('can:manage-users')->prefix('usuarios')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('/{user}', [UserController::class, 'show']);
        Route::patch('/{user}/acceso', [UserController::class, 'update']);
        Route::get('/{user}/auditoria', [UserController::class, 'audit']);
    });
});
