<?php

namespace App\Http\Controllers;

use App\FerreStock\CashDrawer;
use App\FerreStock\Inventory;
use App\FerreStock\Payments;
use App\FerreStock\QuoteService;
use App\FerreStock\SaleService;
use App\Http\Requests\PosRequest;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Sale;
use App\Models\Stock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(PosRequest $request): View|JsonResponse
    {
        $user = $request->user();
        $found = $this->findQuotes($request->validated('cliente'));
        if ($request->ajax() && $request->has('buscar')) {
            return view('pos.found-quotes', ['found' => $found, 'search' => $request->validated('cliente')]);
        }
        $drafts = Sale::where('status', 'draft')->with('customer:id,name');
        $accepted = Quote::where('status', 'accepted')->where('valid_until', '>', now())->with('customer:id,name');
        $sale = $request->filled('sale') ? (clone $drafts)->with('saleLines')->findOrFail($request->integer('sale')) : null;
        $quote = $request->filled('quote') ? (clone $accepted)->with('quoteLines')->findOrFail($request->integer('quote')) : null;
        $lines = $quote?->quoteLines ?? $sale?->saleLines ?? collect();
        $locations = Location::where('active', true)->orderBy('name')->pluck('name', 'id');
        $balances = Stock::whereIn('product_id', $lines->pluck('product_id'))->get()
            ->mapWithKeys(fn (Stock $stock) => [$stock->product_id.'-'.$stock->location_id => Inventory::available($stock)]);
        $contacts = Customer::where('active', true)->orderByRaw("case when kind = 'counter' then 0 else 1 end")->orderBy('name')->orderBy('id')->get(['id', 'name', 'kind', 'code']);
        $customers = $contacts->pluck('name', 'id');
        $term = '%'.$request->validated('q').'%';
        $products = Product::where('active', true)->where(fn ($query) => $query->where('sku', 'like', $term)->orWhere('name', 'like', $term))
            ->with(['unit:id,name', 'presentations' => fn ($query) => $query->where('active', true)->select('id', 'product_id', 'name', 'factor')])
            ->orderBy('sku')->get(['id', 'sku', 'name', 'price', 'unit_id', 'image_path'])
            ->each(fn (Product $product) => $product->setAttribute('image_url', $product->imageUrl())->makeHidden('image_path'));
        $drafts = $drafts->latest('id')->get(['id', 'customer_id', 'total']);
        $accepted = $accepted->latest('id')->get(['id', 'customer_id', 'total', 'valid_until']);
        $data = compact('sale', 'quote', 'locations', 'balances', 'customers', 'products', 'drafts', 'accepted', 'found');

        if ($request->is('api/*')) {
            return response()->json($data);
        }
        $counterId = $contacts->firstWhere('kind', 'counter')?->id;
        $stores = Location::where('active', true)->where('kind', 'store')->pluck('id')->all();
        $pendingQuotes = Quote::where('status', 'draft')->where('valid_until', '>', now())->with('customer:id,name')
            ->latest('id')->get(['id', 'customer_id', 'total', 'valid_until']);

        $cashShift = app(CashDrawer::class)->active($user);

        return view('pos.index', $data + compact('cashShift', 'user', 'lines', 'stores', 'pendingQuotes', 'contacts', 'counterId'));
    }

    /**
     * Cotizaciones de un cliente que llega a la tienda, por su nombre, teléfono o número.
     *
     * @return Collection<int, Quote>
     */
    private function findQuotes(?string $search): Collection
    {
        if (blank($search)) {
            return new Collection;
        }
        $number = ltrim($search, '# ');

        return Quote::with('customer:id,name')
            ->where(fn (Builder $match) => $match
                ->whereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', "%$search%"))
                ->orWhereIn('id', QuoteRequest::where('phone', 'like', "%$search%")->whereNotNull('quote_id')->select('quote_id'))
                ->when(ctype_digit($number), fn (Builder $query) => $query->orWhere('id', (int) $number)))
            ->latest('id')->limit(10)->get();
    }

    public function save(PosRequest $request, ?int $sale = null): JsonResponse|RedirectResponse
    {
        $id = $this->sales->draft($request->integer('customer_id'), $request->validated('items'), $sale);

        return $request->is('api/*') ? response()->json(['data' => Sale::with('saleLines')->findOrFail($id)], $sale ? 200 : 201)
            : to_route('pos.index', ['sale' => $id]);
    }

    public function quote(PosRequest $request, QuoteService $quotes): JsonResponse|RedirectResponse
    {
        $id = $quotes->draft($request->integer('customer_id'), $request->validated('valid_until'), $request->validated('items'));

        return $request->is('api/*') ? response()->json(['data' => Quote::with('quoteLines')->findOrFail($id)], 201)
            : to_route('pos.index')->with('status', "Cotización #$id guardada. Cuando el cliente confirme, abrí «Cotizaciones por aprobar» y elegí «Aceptar».");
    }

    public function quoteStatus(PosRequest $request, QuoteService $quotes, int $quote): JsonResponse|RedirectResponse
    {
        $status = $request->validated('status');
        $quotes->transition($quote, $status);

        if ($request->is('api/*')) {
            return response()->json(['data' => ['id' => $quote, 'status' => $status]]);
        }

        return $status === 'accepted'
            ? to_route('pos.index', ['quote' => $quote])->with('status', 'Cotización aceptada.')
            : to_route('pos.index')->with('status', 'Cotización actualizada.');
    }

    public function charge(PosRequest $request, Payments $payments, int $id): JsonResponse|RedirectResponse
    {
        $convert = $request->routeIs('*pos.convert');
        $document = $convert ? Quote::findOrFail($id) : Sale::findOrFail($id);
        $tender = $payments->tender($document->total, $request->validated());
        $args = [$id, $request->validated('allocations') ?? [], $tender, $request->validated('request_key'),
            $request->boolean('immediate'), $request->validated('immediate_allocations') ?? [], ! $request->is('api/*')];
        $receipt = $convert ? $this->sales->convertQuote(...$args) : $this->sales->confirm(...$args);

        return $request->is('api/*') ? response()->json(['data' => $receipt]) : to_route('pos.index')->with('receipt', $receipt);
    }
}
