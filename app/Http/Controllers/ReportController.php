<?php

namespace App\Http\Controllers;

use App\FerreStock\Queries;
use App\Http\Requests\ReportRequest;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(private Queries $queries) {}

    /**
     * Lleva al primer reporte que el rol puede consultar.
     */
    public function index(Request $request): RedirectResponse
    {
        abort_if($request->is('api/*'), 404);
        abort_unless($request->user()?->active, 403);

        return redirect()->route($request->user()->role === 'warehouse' ? 'reports.stock' : 'reports.sales');
    }

    public function sales(ReportRequest $request): View|JsonResponse
    {
        [$from, $to] = $request->period();
        $report = $this->queries->salesReport($from, $to);
        $rules = Queries::SALES_REPORT_RULES;

        if ($request->is('api/*')) {
            return response()->json(['data' => $report + ['from' => $from, 'to' => $to], 'rules' => $rules]);
        }

        return view($request->ajax() ? 'reports.sales-body' : 'reports.sales', compact('report', 'rules', 'from', 'to') + ['user' => $request->user()]);
    }

    public function topProducts(ReportRequest $request): View|JsonResponse
    {
        [$from, $to] = $request->period();
        $order = $request->validated('order') ?? 'units';
        $limit = (int) ($request->validated('limit') ?? 10);
        $rows = $this->queries->topProducts($from, $to, $order, $limit, $request->validated('q'));
        $rules = Queries::TOP_PRODUCTS_RULES;

        if ($request->is('api/*')) {
            return response()->json(['data' => $rows, 'from' => $from, 'to' => $to, 'order' => $order, 'limit' => $limit, 'rules' => $rules]);
        }

        return view($request->ajax() ? 'reports.top-products-body' : 'reports.top-products', compact('rows', 'rules', 'from', 'to', 'order', 'limit') + ['user' => $request->user()]);
    }

    public function stock(ReportRequest $request): View|JsonResponse
    {
        $user = $request->user();
        $location = $request->integer('location_id') ?: null;
        $below = $request->boolean('below_minimum');
        $search = $request->validated('q');
        $totals = $this->queries->stockReport($location, $below, $search);
        $rows = $this->queries->stock(null, $location, $below, $request->integer('page', 1), $search)->withQueryString();
        $rules = Queries::STOCK_REPORT_RULES;

        if ($request->is('api/*')) {
            return response()->json(['data' => $totals, 'stock' => $rows, 'rules' => $rules]);
        }
        if ($request->ajax()) {
            return view('reports.stock-body', compact('totals', 'rows'));
        }
        $locations = Location::where('active', true)
            ->when($user->role === 'warehouse', fn ($q) => $q->whereHas('locationUsers', fn ($link) => $link->where('user_id', $user->id)))
            ->orderBy('name')->pluck('name', 'id')->all();

        return view('reports.stock', compact('totals', 'rows', 'rules', 'locations', 'user'));
    }
}
