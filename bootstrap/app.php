<?php

use App\FerreStock\RuleViolation;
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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (RuleViolation $exception, Request $request): JsonResponse|RedirectResponse|null {
            if ($request->is('api/*')) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            if ($request->routeIs('purchases.*', 'pos.*', 'dispatches.*', 'transfers.*', 'sales.*')) {
                $bag = match (true) {
                    $request->routeIs('pos.*') => 'pos',
                    $request->routeIs('dispatches.*') => 'dispatch',
                    $request->routeIs('transfers.*') => 'transfer',
                    $request->routeIs('sales.*') => 'sale',
                    default => 'purchase',
                };

                return back()->withInput()->withErrors([$bag => $exception->getMessage()]);
            }

            return null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
