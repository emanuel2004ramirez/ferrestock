<?php

namespace App\Http\Controllers;

use App\FerreStock\PurchaseService;
use App\Http\Requests\PurchaseRequest;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Purchase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class PurchaseController extends Controller
{
    public function __construct(private PurchaseService $service) {}

    public function index(PurchaseRequest $request): JsonResponse|View
    {
        $user = $request->user();
        $rows = Purchase::with('provider:id,name')
            ->when($user->role === 'warehouse', fn ($q) => $q->whereIn('status', ['approved', 'received']))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($match) => $match->where('id', $request->integer('q'))->orWhereHas('provider', fn ($p) => $p->where('name', 'like', '%'.$request->validated('q').'%'))))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->validated('status')))
            ->latest('id')->paginate(25)->withQueryString();
        if ($request->is('api/*')) {
            return response()->json($rows);
        }
        if ($request->ajax()) {
            return view('purchases.rows', compact('rows'));
        }

        return view('purchases.index', compact('rows', 'user'));
    }

    public function create(PurchaseRequest $request): View
    {
        return view('purchases.create', ['user' => $request->user()] + $this->draftOptions());
    }

    private function draftOptions(): array
    {
        return ['providers' => Provider::where('active', true)->orderBy('name')->pluck('name', 'id'),
            'products' => Product::with(['presentations' => fn ($q) => $q->where('active', true)])->where('active', true)->orderBy('sku')->get(['id', 'name', 'sku'])];
    }

    public function show(PurchaseRequest $request, Purchase $purchase): JsonResponse|View
    {
        $user = $request->user();
        $warehouse = $user->role === 'warehouse';
        abort_if($warehouse && ! in_array($purchase->status, ['approved', 'received'], true), 403);
        $assigned = LocationUser::where('user_id', $user->id)->select('location_id');
        $purchase->load(['provider:id,name', 'purchaseLines', 'receipts' => fn ($q) => $q->when($warehouse, fn ($r) => $r->whereIn('location_id', $assigned))->with(['location:id,name', 'receiptLines', 'receiptReversal'])]);
        if ($request->is('api/*')) {
            return response()->json(['data' => $purchase]);
        }
        $purchase->load('receipts.movements.product:id,sku,name');
        $locations = Location::where('active', true)->when($warehouse, fn ($q) => $q->whereIn('id', $assigned))->orderBy('name')->pluck('name', 'id');

        return view('purchases.show', compact('user', 'purchase', 'locations') + ($purchase->status === 'draft' ? $this->draftOptions() : []));
    }

    public function save(PurchaseRequest $request, ?int $purchase = null): JsonResponse|RedirectResponse
    {
        $id = $this->service->draft($request->integer('provider_id'), $request->validated('items'), $purchase);

        return $this->completed($request, $id, ['purchase_id' => $id], $purchase === null ? 201 : 200);
    }

    public function approve(PurchaseRequest $request, int $purchase): JsonResponse|RedirectResponse
    {
        $this->service->approve($purchase);

        return $this->completed($request, $purchase, ['status' => 'approved']);
    }

    public function receive(PurchaseRequest $request, int $purchase): JsonResponse|RedirectResponse
    {
        $id = $this->service->receive($purchase, $request->integer('location_id'), $request->validated('quantities'), $request->validated('request_key'));

        return $this->completed($request, $purchase, ['receipt_id' => $id]);
    }

    public function cancel(PurchaseRequest $request, int $purchase): JsonResponse|RedirectResponse
    {
        $this->service->cancel($purchase, $request->validated('reason'), $request->validated('request_key'));

        return $this->completed($request, $purchase, ['status' => 'cancelled']);
    }

    public function reverse(PurchaseRequest $request, Purchase $purchase, int $receipt): JsonResponse|RedirectResponse
    {
        $purchase->receipts()->findOrFail($receipt);
        $id = $this->service->reverse($receipt, $request->validated('reason'), $request->validated('request_key'));

        return $this->completed($request, $purchase->id, ['reversal_id' => $id]);
    }

    private function completed(PurchaseRequest $request, int $purchase, array $result, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->is('api/*') ? response()->json($result, $status) : redirect()->route('purchases.show', $purchase)->with('status', 'Compra actualizada.');
    }
}
