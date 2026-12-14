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
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        Gate::define('manage-users', fn (User $user): bool => $user->active && $user->isAdmin());
        Gate::define('manage-catalogs', fn (User $user): bool => $user->active && $user->isAdmin());
        // Quien no es root elimina sin enterarse de que el registro puede recuperarse.
        Gate::define('view-trash', fn (User $user): Response => $user->active && $user->role === 'root'
            ? Response::allow() : Response::denyAsNotFound());
        // Caja registra clientes nuevos; editar o borrar catálogos sigue siendo de administración.
        Gate::define('create-catalog', fn (User $user, string $catalog): bool => $user->active
            && ($user->isAdmin() || ($user->role === 'cashier' && $catalog === 'clientes')));

        // Protege la cuota gratuita de Gemini: límites por usuario, no por IP compartida.
        RateLimiter::for('assistant', fn (Request $request) => [
            Limit::perMinute(config('assistant.limits.per_minute'))->by('assistant:'.($request->user()?->id ?? $request->ip())),
            Limit::perDay(config('assistant.limits.per_day'))->by('assistant-day:'.($request->user()?->id ?? $request->ip())),
        ]);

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
