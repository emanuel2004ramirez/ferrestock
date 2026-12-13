<?php

namespace App\Http\Controllers;

use App\FerreStock\Queries;
use App\FerreStock\ReturnService;
use App\FerreStock\SaleService;
use App\Http\Requests\SaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Delivery;
use App\Models\Location;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Sale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function __construct(private SaleService $sales, private ReturnService $returns, private Queries $queries) {}

    /**
     * Ventas confirmadas o anuladas, con la misma consulta alimenta la página, su parcial dinámico y la API.
     */
    public function index(SaleRequest $request): View|JsonResponse
    {
        $rows = $this->queries->confirmedSales($request->validated('status'), $request->integer('page', 1), $request->validated('q'))->withQueryString();

        if ($request->is('api/*')) {
            return response()->json($rows->through(fn (Sale $sale): array => [
                'id' => $sale->id, 'number' => 'V-'.$sale->id, 'status' => $sale->status, 'status_label' => SaleResource::STATUSES[$sale->status],
                'total' => $sale->total, 'fulfillment' => $sale->fulfillment(), 'confirmed_at' => $sale->confirmed_at?->toIso8601String(), 'customer' => ['id' => $sale->customer_id, 'name' => $sale->customer->name],
            ]));
        }

        return $request->ajax() ? view('sales.rows', compact('rows')) : view('sales.index', ['rows' => $rows, 'user' => $request->user()]);
    }

    public function show(SaleRequest $request, int $sale): View|SaleResource
    {
        $record = $this->queries->sale($sale);
        if ($request->is('api/*')) {
            return SaleResource::make($record);
        }
        $document = SaleResource::make($record)->resolve($request);

        return view('sales.show', [
            'sale' => $record, 'document' => $document, 'user' => $request->user(),
            'locations' => Location::where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    /**
     * Mueve a otra ubicación una cantidad pendiente de una reserva. Lo ya entregado no se mueve.
     */
    public function reassign(SaleRequest $request, int $sale): JsonResponse|RedirectResponse
    {
        $reservation = Reservation::whereHas('saleLine', fn ($line) => $line->where('sale_id', $sale))->findOrFail($request->integer('reservation_id'));
        $dispatch = $this->sales->reassign($reservation->id, $request->integer('destination_id'), $request->validated('quantity'), $request->validated('request_key'));

        return $this->completed($request, $sale, ['dispatch_id' => $dispatch], 'Reserva reasignada. El nuevo despacho debe prepararse otra vez.', 201);
    }

    /**
     * Cancela unidades pendientes de una venta con entregas y reembolsa su valor al pago original.
     */
    public function cancelPending(SaleRequest $request, int $sale): JsonResponse|RedirectResponse
    {
        $cancellation = $this->sales->cancelPending($sale, $request->validated('quantities'), $request->validated('reason'), $request->validated('request_key'));

        return $this->completed($request, $sale, ['cancellation_id' => $cancellation, 'refunds' => $this->refunds('cancellation_id', $cancellation)], 'Pendientes cancelados y reembolsados.', 201);
    }

    public function void(SaleRequest $request, int $sale): JsonResponse|RedirectResponse
    {
        $cancellation = $this->sales->void($sale, $request->validated('reason'), $request->validated('request_key'));

        return $this->completed($request, $sale, [
            'status' => Sale::findOrFail($sale)->status, 'cancellation_id' => $cancellation ?: null,
            'refunds' => $cancellation ? $this->refunds('cancellation_id', $cancellation) : [],
        ], 'Venta anulada.');
    }

    /**
     * Devolución desde la entrega original. El reembolso, completo o menor, se reparte entre los pagos originales.
     */
    public function returnGoods(SaleRequest $request, int $sale): JsonResponse|RedirectResponse
    {
        $delivery = Delivery::whereHas('dispatch', fn ($dispatch) => $dispatch->where('sale_id', $sale))->findOrFail($request->integer('delivery_id'));
        $refund = $request->validated('refund');
        $return = $this->returns->record($delivery->id, $request->integer('location_id'), $request->validated('items'), $request->validated('reason'), $request->validated('request_key'), $refund === '' ? null : $refund);

        return $this->completed($request, $sale, ['return_id' => $return, 'refunds' => $this->refunds('sales_return_id', $return)], 'Devolución registrada.', 201);
    }

    /**
     * @return list<array{payment_id: int, amount: string}>
     */
    private function refunds(string $column, int $document): array
    {
        return Refund::where($column, $document)->orderBy('id')->get()
            ->map(fn (Refund $refund): array => ['payment_id' => $refund->payment_id, 'amount' => bcadd((string) $refund->amount, '0', 2)])->all();
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function completed(SaleRequest $request, int $sale, array $result, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->is('api/*') ? response()->json($result, $status) : redirect()->route('sales.show', $sale)->with('status', $message);
    }
}
