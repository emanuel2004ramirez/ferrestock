<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra por dirección lo que el menú de cada rol no ofrece. La cuenta de pantalla de entregas solo
 * puede ver turnos y cerrar sesión. Caja y bodega no entran a catálogos, asistente ni reportes;
 * caja conserva los clientes porque los registra al vender.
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

        $role = $request->user()?->role;
        if (in_array($role, ['cashier', 'warehouse'], true)) {
            $customers = $role === 'cashier' && $request->route('catalog') === 'clientes';
            abort_if($request->routeIs('assistant.*', 'reports.*') || ($request->routeIs('catalogs.*') && ! $customers), 403);
        }

        return $next($request);
    }
}
