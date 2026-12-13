<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La cuenta de pantalla de entregas solo puede ver turnos y cerrar sesión. Se niega todo lo demás,
 * incluidas las rutas que solo exigen una sesión iniciada.
 */
class RestrictDisplayAccount
{
    private const ALLOWED = ['display.*', 'inicio', 'logout', 'api.me', 'api.logout'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->role === 'display' && ! $request->routeIs(...self::ALLOWED), 403);

        return $next($request);
    }
}
