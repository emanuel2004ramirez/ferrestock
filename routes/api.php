<?php

use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\PickupController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DispatchController;
use Illuminate\Support\Facades\Route;

Route::get('turnos/{location}', [PickupController::class, 'queue'])->whereNumber('location')->middleware('throttle:60,1,turnos');

Route::get('tickets/{publicId}', [DispatchController::class, 'ticket'])->where('publicId', '[a-f0-9]{48}')->middleware('throttle:60,1,tickets')->name('api.tickets.show');

Route::post('/login', [LoginController::class, 'store'])
    ->middleware('throttle:6,1,api-login');

Route::middleware(['auth:sanctum', 'throttle:60,1,api-auth', 'restrict.display'])->group(function () {
    Route::name('api.')->group(__DIR__.'/inventory.php');
    Route::name('api.')->group(__DIR__.'/purchases.php');
    Route::name('api.')->group(__DIR__.'/pos.php');
    Route::name('api.')->group(__DIR__.'/dispatches.php');
    Route::name('api.')->group(__DIR__.'/transfers.php');
    Route::name('api.')->group(__DIR__.'/sales.php');
    Route::name('api.')->group(__DIR__.'/reports.php');
    Route::name('api.')->group(__DIR__.'/assistant.php');
    Route::get('/catalogos/presentaciones/barras/{barcode}', [CatalogController::class, 'scan']);
    Route::name('api.catalogs.')->group(function () {
        $api = true;
        require __DIR__.'/catalogs.php';
    });

    Route::controller(PickupController::class)->group(function (): void {
        Route::post('ubicaciones/{location}/posiciones', 'createBin')->whereNumber('location');
        Route::get('ubicaciones/{location}/productos/{product}/posiciones', 'positions')->whereNumber(['location', 'product']);
        Route::post('ubicaciones/{location}/productos/{product}/mover', 'move')->whereNumber(['location', 'product']);
        Route::post('despachos/{id}/qr', 'issue')->whereNumber('id');
        Route::delete('despachos/{id}/qr', 'revoke')->whereNumber('id');
        Route::post('despachos/qr/validar', 'inspect');
        Route::post('despachos/qr/confirmar', 'confirm');
    });

    Route::get('/me', [LoginController::class, 'show'])->name('api.me');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('api.logout');

    Route::middleware('can:manage-users')->prefix('usuarios')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('/{user}', [UserController::class, 'show']);
        Route::patch('/{user}/acceso', [UserController::class, 'update']);
        Route::get('/{user}/auditoria', [UserController::class, 'audit']);
    });
});
