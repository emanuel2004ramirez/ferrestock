<?php

namespace App\Http\Controllers;

use App\FerreStock\CashDrawer;
use App\Models\CashShift;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashShiftController extends Controller
{
    public function index(Request $request, CashDrawer $drawer): View
    {
        $user = $request->user();
        abort_unless($user->active && $user->hasRole('admin', 'cashier'), 403);

        $activeShift = $drawer->active($user);
        if ($user->isAdmin() && $request->filled('turno')) {
            $activeShift = CashShift::whereNull('closed_at')->findOrFail($request->integer('turno'));
        }

        $totals = $activeShift ? $drawer->totals($activeShift) : null;
        $locations = Location::where('active', true)->where('kind', 'store')->orderBy('name')->pluck('name', 'id');
        $history = CashShift::with(['location', 'operator'])
            ->when(! $user->isAdmin(), fn ($query) => $query->where('created_by', $user->id))
            ->latest('id')->paginate(15);

        return view('pos.cash', compact('user', 'activeShift', 'totals', 'locations', 'history'));
    }

    public function open(Request $request, CashDrawer $drawer): RedirectResponse
    {
        abort_unless($request->user()->active && $request->user()->hasRole('admin', 'cashier'), 403);
        $fields = $request->validate([
            'location_id' => ['required', 'integer', 'min:1'],
            'register' => ['required', 'regex:/^[A-Za-z0-9-]{1,32}$/D'],
            'opening_cash' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D'],
            'request_key' => ['required', 'string', 'max:128'],
        ]);
        $drawer->open((int) $fields['location_id'], $fields['register'], $fields['opening_cash'], $fields['request_key']);

        return to_route('pos.cash.index')->with('status', 'Turno de caja abierto.');
    }

    public function close(Request $request, CashDrawer $drawer, int $shift): RedirectResponse
    {
        abort_unless($request->user()->active && $request->user()->hasRole('admin', 'cashier'), 403);
        $fields = $request->validate([
            'counted_cash' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D'],
            'request_key' => ['required', 'string', 'max:128'],
        ]);
        $drawer->close($shift, $fields['counted_cash'], $fields['request_key']);

        return to_route('pos.cash.index')->with('status', 'Turno cerrado. El arqueo quedó en el historial.');
    }
}
