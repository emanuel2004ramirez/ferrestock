<?php

namespace App\Providers;

use App\FerreStock\Actor;
use App\FerreStock\Operation;
use App\Models\Adjustment;
use App\Models\CancellationLine;
use App\Models\DeliveryLine;
use App\Models\Receipt;
use App\Models\ReceiptReversal;
use App\Models\Reservation;
use App\Models\SalesReturnLine;
use App\Models\TransferLine;
use App\Models\TransferReceiptLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Actor::class);
        $this->app->scoped(Operation::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-users', fn (User $user): bool => $user->active && $user->role === 'admin');
        Gate::define('manage-catalogs', fn (User $user): bool => $user->active && $user->role === 'admin');

        Relation::morphMap([
            Adjustment::class,
            Reservation::class,
            DeliveryLine::class,
            CancellationLine::class,
            Receipt::class,
            ReceiptReversal::class,
            TransferLine::class,
            TransferReceiptLine::class,
            SalesReturnLine::class,
        ]);
    }
}
