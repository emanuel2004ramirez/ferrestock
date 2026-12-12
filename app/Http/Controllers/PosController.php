<?php

namespace App\Http\Controllers;

use App\FerreStock\Inventory;
use App\FerreStock\Payments;
use App\FerreStock\SaleService;
use App\Http\Requests\PosRequest;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Stock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(PosRequest $request): View|JsonResponse
    {
        $user = $request->user();
        $drafts = Sale::where('status', 'draft')->with('customer:id,name');
        $accepted = Quote::where('status', 'accepted')->where('valid_until', '>', now())->with('customer:id,name');
        $sale = $request->filled('sale') ? (clone $drafts)->with('saleLines')->findOrFail($request->integer('sale')) : null;
        $quote = $request->filled('quote') ? (clone $accepted)->with('quoteLines')->findOrFail($request->integer('quote')) : null;
        $lines = $quote?->quoteLines ?? $sale?->saleLines ?? collect();
        $locations = Location::where('active', true)->orderBy('name')->pluck('name', 'id');
        $balances = Stock::whereIn('product_id', $lines->pluck('product_id'))->get()
            ->mapWithKeys(fn (Stock $stock) => [$stock->product_id.'-'.$stock->location_id => Inventory::available($stock)]);
        $customers = Customer::where('active', true)->orderByRaw("case when kind = 'counter' then 0 else 1 end")->orderBy('name')->pluck('name', 'id');
        $term = '%'.$request->validated('q').'%';
        $products = Product::where('active', true)->where(fn ($query) => $query->where('sku', 'like', $term)->orWhere('name', 'like', $term))
            ->with(['unit:id,name', 'presentations' => fn ($query) => $query->where('active', true)->select('id', 'product_id', 'name', 'factor')])
            ->orderBy('sku')->get(['id', 'sku', 'name', 'price', 'unit_id']);
        $drafts = $drafts->latest('id')->get(['id', 'customer_id', 'total']);
        $accepted = $accepted->latest('id')->get(['id', 'customer_id', 'total', 'valid_until']);
        $data = compact('sale', 'quote', 'locations', 'balances', 'customers', 'products', 'drafts', 'accepted');

        return $request->is('api/*') ? response()->json($data) : view('pos.index', $data + compact('user', 'lines'));
    }

    public function save(PosRequest $request, ?int $sale = null): JsonResponse|RedirectResponse
    {
        $id = $this->sales->draft($request->integer('customer_id'), $request->validated('items'), $sale);

        return $request->is('api/*') ? response()->json(['data' => Sale::with('saleLines')->findOrFail($id)], $sale ? 200 : 201)
            : to_route('pos.index', ['sale' => $id]);
    }

    public function charge(PosRequest $request, Payments $payments, int $id): JsonResponse|RedirectResponse
    {
        $convert = $request->routeIs('*pos.convert');
        $document = $convert ? Quote::findOrFail($id) : Sale::findOrFail($id);
        $tender = $payments->tender($document->total, $request->validated());
        $args = [$id, $request->validated('allocations'), $tender, $request->validated('request_key'), $request->boolean('immediate')];
        $receipt = $convert ? $this->sales->convertQuote(...$args) : $this->sales->confirm(...$args);

        return $request->is('api/*') ? response()->json(['data' => $receipt]) : to_route('pos.index')->with('receipt', $receipt);
    }
}
