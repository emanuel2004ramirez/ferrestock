<?php

namespace App\Http\Controllers;

use App\FerreStock\Queries;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * El tablero y sus actualizaciones requieren acceso a la ubicación.
 */
class DisplayController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $locations = $this->visibleLocations($request->user())->orderBy('name')->get(['id', 'name']);

        return $request->user()->role === 'display' && $locations->count() === 1 && ! $request->boolean('elegir')
            ? to_route('display.show', $locations->first()->id)
            : view('display.index', compact('locations'));
    }

    public function show(Request $request, int $location, Queries $queries): Response|JsonResponse
    {
        $place = $this->visibleLocations($request->user())->whereKey($location)->first(['id', 'name']);
        abort_if($place === null, 403);

        $turns = $queries->queue($location, forDisplay: true);
        if ($request->expectsJson()) {
            return response()->json(['data' => $turns])->header('Cache-Control', 'no-store');
        }

        return response()->view('display.show', ['location' => $place, 'turns' => $turns])
            ->header('Cache-Control', 'no-store');
    }

    /** Administración ve cualquier ubicación activa; una pantalla, solo las que tiene asignadas. */
    private function visibleLocations(User $user): Builder
    {
        abort_unless($user->active && ($user->isAdmin() || $user->role === 'display'), 403);

        return Location::where('active', true)->when($user->role === 'display',
            fn (Builder $query) => $query->whereHas('locationUsers', fn (Builder $link) => $link->where('user_id', $user->id)));
    }
}
