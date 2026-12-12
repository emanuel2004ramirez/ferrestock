<?php

namespace App\Http\Controllers;

use App\FerreStock\Queries;
use App\FerreStock\TransferService;
use App\Http\Requests\TransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\Location;
use App\Models\Product;
use App\Models\Transfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\View\View;

class TransferController extends Controller
{
    public function __construct(private TransferService $transfers, private Queries $queries) {}

    /**
     * Listado de traslados. La misma consulta alimenta la página, su parcial dinámico y la API.
     */
    public function index(TransferRequest $request): View|AnonymousResourceCollection
    {
        $rows = $this->queries->transfers(
            $request->integer('location_id') ?: null,
            $request->validated('status'),
            $request->integer('page', 1),
            $request->validated('q'),
        )->withQueryString();

        if ($request->is('api/*')) {
            return TransferResource::collection($rows);
        }
        if ($request->ajax()) {
            return view('transfers.rows', ['rows' => $rows, 'user' => $request->user(), 'queries' => $this->queries]);
        }

        $user = $request->user();
        $locations = Location::query()
            ->when($user->role === 'warehouse', fn ($q) => $q->whereHas('locationUsers', fn ($link) => $link->where('user_id', $user->id)))
            ->where('active', true)->orderBy('name')->pluck('name', 'id')->all();
        $options = $user->role === 'admin' ? [
            'allLocations' => Location::where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'products' => Product::where('active', true)->orderBy('sku')->get(['id', 'name', 'sku']),
        ] : [];

        return view('transfers.index', ['rows' => $rows, 'user' => $user, 'locations' => $locations, 'queries' => $this->queries] + $options);
    }

    public function show(TransferRequest $request, int $transfer): View|TransferResource
    {
        $record = $this->queries->transfer($transfer);
        if ($request->is('api/*')) {
            return TransferResource::make($record);
        }

        return view('transfers.show', ['transfer' => $record, 'user' => $request->user(), 'actions' => $this->queries->transferActions($record, $request->user())]);
    }

    public function store(TransferRequest $request): JsonResponse|RedirectResponse
    {
        $items = [];
        foreach ($request->validated('items') as $item) {
            $items[$item['product_id']] = $item['quantity'];
        }
        $id = $this->transfers->request($request->integer('origin_id'), $request->integer('destination_id'), $items, $request->validated('request_key'));

        return $this->completed($request, $id, ['transfer_id' => $id], 'Traslado solicitado.', 201);
    }

    public function prepare(TransferRequest $request, int $transfer): JsonResponse|RedirectResponse
    {
        $this->transfers->prepare($transfer, $request->validated('request_key'));

        return $this->completed($request, $transfer, ['id' => $transfer] + $this->statusOf($transfer), 'El traslado quedó en preparación y la mercancía reservada en el origen.');
    }

    public function ship(TransferRequest $request, int $transfer): JsonResponse|RedirectResponse
    {
        $this->transfers->ship($transfer, $request->validated('request_key'));

        return $this->completed($request, $transfer, ['id' => $transfer] + $this->statusOf($transfer), 'Traslado despachado: la mercancía salió del origen y está en tránsito.');
    }

    public function receive(TransferRequest $request, int $transfer): JsonResponse|RedirectResponse
    {
        $receipt = $this->transfers->receive($transfer, $request->validated('quantities'), $request->validated('request_key'));

        return $this->completed($request, $transfer, ['receipt_id' => $receipt] + $this->statusOf($transfer), 'Recepción registrada.', 201);
    }

    public function difference(TransferRequest $request, int $transfer): JsonResponse|RedirectResponse
    {
        $receipt = $this->transfers->difference($transfer, $request->validated('quantities'), $request->validated('kind'), $request->validated('reason'), $request->validated('request_key'));

        return $this->completed($request, $transfer, ['receipt_id' => $receipt] + $this->statusOf($transfer), 'Diferencia resuelta.', 201);
    }

    public function cancel(TransferRequest $request, int $transfer): JsonResponse|RedirectResponse
    {
        $this->transfers->cancel($transfer, $request->validated('request_key'));

        return $this->completed($request, $transfer, ['id' => $transfer] + $this->statusOf($transfer), 'Traslado cancelado.');
    }

    /**
     * @return array{status: string}
     */
    private function statusOf(int $transfer): array
    {
        return ['status' => Transfer::findOrFail($transfer)->status];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function completed(TransferRequest $request, int $transfer, array $result, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->is('api/*')
            ? response()->json($result, $status)
            : redirect()->route('transfers.show', $transfer)->with('status', $message);
    }
}
