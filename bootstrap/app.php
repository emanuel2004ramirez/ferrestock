<?php

use App\FerreStock\RuleViolation;
use App\Http\Middleware\RestrictDisplayAccount;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo(fn () => route('inicio'));
        $middleware->alias(['restrict.display' => RestrictDisplayAccount::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (RuleViolation $exception, Request $request): JsonResponse|RedirectResponse|null {
            if ($request->is('api/*')) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            if ($request->routeIs('purchases.*', 'pos.*', 'dispatches.*', 'transfers.*', 'sales.*', 'store.*', 'quote-requests.*')) {
                $bag = match (true) {
                    $request->routeIs('pos.*') => 'pos',
                    $request->routeIs('dispatches.*') => 'dispatch',
                    $request->routeIs('transfers.*') => 'transfer',
                    $request->routeIs('sales.*') => 'sale',
                    $request->routeIs('store.*') => 'store',
                    $request->routeIs('quote-requests.*') => 'request',
                    default => 'purchase',
                };

                // Los códigos de retiro no se conservan en la sesión.
                return back()->withInput($request->except(['ticket_code', 'token']))->withErrors([$bag => $exception->getMessage()]);
            }

            return null;
        });
        $exceptions->dontFlash(['ticket_code', 'token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
