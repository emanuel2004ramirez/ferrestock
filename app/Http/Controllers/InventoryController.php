<?php

namespace App\Http\Controllers;

use App\FerreStock\Inventory;
use App\FerreStock\Queries;
use App\FerreStock\RuleViolation;
use App\Http\Requests\InventoryRequest;
use App\Models\Location;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class InventoryController extends Controller
{
    public function index(InventoryRequest $request, Queries $queries): View|JsonResponse
    {
        $product = $request->integer('product_id') ?: null;
        $location = $request->integer('location_id') ?: null;
        $page = $request->integer('page', 1);
        $history = $request->routeIs('*inventory.movements');
        $rows = $history
            ? $queries->movements($product, $location, $page, $request->validated('q'))
            : $queries->stock($product, $location, page: $page, search: $request->validated('q'));
        $rows->withQueryString();

        if ($request->is('api/*')) {
            return response()->json($rows);
        }
        if ($request->ajax()) {
            return view('inventory.rows', compact('rows', 'history'));
        }
        $user = $request->user();
        $locations = Location::query()
            ->when($user->role === 'warehouse', fn ($q) => $q->whereHas('locationUsers', fn ($link) => $link->where('user_id', $user->id)))
            ->where('active', true)->orderBy('name')->pluck('name', 'id')->all();
        $products = ! $history && $user->role === 'admin'
            ? Product::where('active', true)->orderBy('sku')->get(['id', 'name', 'sku'])->mapWithKeys(fn ($p) => [$p->id => $p->sku.' · '.$p->name])->all()
            : [];

        return view('inventory.index', compact('rows', 'history', 'user', 'locations', 'products'));
    }

    public function store(InventoryRequest $request, Inventory $inventory): RedirectResponse|JsonResponse
    {
        $product = $request->integer('product_id');
        $location = $request->integer('location_id');
        $quantity = (string) $request->validated('quantity');
        try {
            if ($request->routeIs('*inventory.adjust')) {
                $id = $inventory->adjust($product, $location, $request->validated('kind'), $quantity, $request->validated('reason'), $request->validated('request_key'));
                $result = ['adjustment_id' => $id];
            } else {
                $inventory->minimum($product, $location, $quantity);
                $result = ['minimum' => $quantity];
            }
        } catch (RuleViolation $exception) {
            if ($request->is('api/*')) {
                throw $exception;
            }

            return back()->withInput()->withErrors(['inventory' => $exception->getMessage()]);
        }

        return $request->is('api/*') ? response()->json($result) : redirect()->route('inventory.index', [
            'product_id' => $product, 'location_id' => $location,
        ])->with('status', 'Inventario actualizado.');
    }
}
