<?php

namespace App\Http\Controllers;

use App\FerreStock\Storefront;
use App\Http\Requests\QuoteRequestRequest;
use App\Models\Customer;
use App\Models\QuoteRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class QuoteRequestController extends Controller
{
    public function __construct(private Storefront $store) {}

    public function index(QuoteRequestRequest $request): View|JsonResponse
    {
        $search = $request->validated('q');
        $rows = QuoteRequest::query()
            ->when($request->validated('status'), fn (Builder $query, string $status) => $query->where('status', $status))
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', "%$search%")->orWhere('phone', 'like', "%$search%")))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id')
            ->paginate(15)->withQueryString();

        if ($request->is('api/*')) {
            return response()->json($rows);
        }

        return view($request->ajax() ? 'quote-requests.rows' : 'quote-requests.index', ['rows' => $rows, 'user' => $request->user()]);
    }

    public function show(QuoteRequestRequest $request, int $quoteRequest): View|JsonResponse
    {
        $record = QuoteRequest::with(['handler:id,name', 'quote.quoteLines'])->findOrFail($quoteRequest);
        $share = $this->store->share($record);
        $known = $record->status === 'pending' ? $this->store->knownCustomer($record) : null;
        $shortages = $record->status === 'quoted' ? [] : $this->store->shortages($record);
        $notice = $shortages === [] ? null : $this->store->outOfStockNotice($record, $shortages);
        if ($request->is('api/*')) {
            return response()->json(['data' => $record->unsetRelation('quote')->toArray() + ['share' => $share, 'known_customer' => $known, 'shortages' => $shortages]]);
        }

        return view('quote-requests.show', [
            'record' => $record, 'share' => $share, 'known' => $known, 'user' => $request->user(),
            'shortages' => $shortages, 'notice' => $notice,
            'customers' => $record->status === 'pending'
                ? Customer::where('active', true)->where('kind', '!=', 'counter')->orderBy('name')->pluck('name', 'id')->all()
                : [],
        ]);
    }

    public function quote(QuoteRequestRequest $request, int $quoteRequest): JsonResponse|RedirectResponse
    {
        $quote = $this->store->quote($quoteRequest, $request->integer('customer_id') ?: null, $request->validated('valid_until'));

        return $request->is('api/*') ? response()->json(['data' => ['quote_id' => $quote]], 201)
            : to_route('quote-requests.show', $quoteRequest)->with('status', "Cotización #$quote creada. Ya podés enviársela al cliente.");
    }

    public function dismiss(QuoteRequestRequest $request, int $quoteRequest): JsonResponse|RedirectResponse
    {
        $this->store->dismiss($quoteRequest);

        return $request->is('api/*') ? response()->json(['data' => ['id' => $quoteRequest, 'status' => 'dismissed']])
            : to_route('quote-requests.index')->with('status', 'Solicitud descartada.');
    }
}
