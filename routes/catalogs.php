<?php

use App\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

Route::prefix('catalogos/{catalog}')
    ->whereIn('catalog', array_keys(CatalogController::MODULES))
    ->controller(CatalogController::class)
    ->group(function () use ($api) {
        Route::get('/', 'index')->name('index');

        Route::middleware('can:create-catalog,catalog')->group(function () use ($api) {
            Route::post('/', 'save')->name('store');

            if (! $api) {
                Route::get('/crear', 'form')->name('create');
            }
        });

        // La papelera es solo de root; los demás reciben 404, como si no existiera.
        Route::middleware('can:view-trash')->group(function (): void {
            Route::get('/papelera', 'index')->name('trash');
            Route::post('/{id}/restaurar', 'restore')->whereNumber('id')->name('restore');
        });

        Route::middleware('can:manage-catalogs')->group(function () use ($api) {
            Route::patch('/{id}', 'save')->whereNumber('id')->name('update');
            Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
            Route::post('/{id}/personal', 'assign')->whereNumber('id')->name('assign');
            Route::delete('/{id}/personal/{assignment}', 'revoke')->whereNumber(['id', 'assignment'])->name('revoke');

            if ($api) {
                Route::get('/{id}/personal', 'assignments')->whereNumber('id')->name('assignments');
            } else {
                Route::get('/{id}/editar', 'form')->whereNumber('id')->name('edit');
            }
        });

        if ($api) {
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        }
    });
