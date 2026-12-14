<?php

use App\Http\Controllers\CashShiftController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'presentacion')->name('home');

Route::get('/ticket/{publicId}', [DispatchController::class, 'ticket'])
    ->where('publicId', '[a-f0-9]{48}')
    ->middleware('throttle:60,1,tickets')
    ->name('tickets.show');

require __DIR__.'/store.php';

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:6,1,web-login')
        ->name('login.store');
});

Route::middleware(['auth', 'restrict.display'])->group(function () {
    require __DIR__.'/inventory.php';
    require __DIR__.'/purchases.php';
    Route::get('/compras/crear', [PurchaseController::class, 'create'])->name('purchases.create');
    require __DIR__.'/pos.php';
    Route::prefix('pos/caja')->name('pos.cash.')->controller(CashShiftController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/abrir', 'open')->name('open');
        Route::post('/{shift}/cerrar', 'close')->whereNumber('shift')->name('close');
    });
    require __DIR__.'/dispatches.php';
    require __DIR__.'/display.php';
    // Pantallas de ticket: solo web. La API ya expone despachos/{id}/qr, qr/validar y qr/confirmar.
    Route::prefix('despachos')->name('dispatches.')->controller(DispatchController::class)->group(function (): void {
        Route::get('validar', 'lookup')->name('lookup');
        Route::post('validar', 'inspect')->name('inspect');
        Route::post('validar/confirmar', 'confirm')->name('confirm');
        Route::post('{dispatch}/ticket', 'issueTicket')->whereNumber('dispatch')->name('ticket.issue');
        Route::delete('{dispatch}/ticket', 'revokeTicket')->whereNumber('dispatch')->name('ticket.revoke');
    });
    require __DIR__.'/quote_requests.php';
    require __DIR__.'/transfers.php';
    require __DIR__.'/sales.php';
    require __DIR__.'/reports.php';
    require __DIR__.'/assistant.php';
    Route::name('catalogs.')->group(function () {
        $api = false;
        require __DIR__.'/catalogs.php';
    });

    Route::get('/inicio', InicioController::class)->name('inicio');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::middleware('can:manage-users')->prefix('usuarios')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/crear', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}/acceso', [UserController::class, 'edit'])->name('edit');
        Route::patch('/{user}/acceso', [UserController::class, 'update'])->name('update');
        Route::patch('/{user}/clave', [UserController::class, 'password'])->name('password');
        Route::get('/{user}/auditoria', [UserController::class, 'audit'])->name('audit');
    });
});
