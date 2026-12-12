<?php

namespace App\Http\Controllers\Api;

use App\FerreStock\BinService;
use App\FerreStock\DispatchQr;
use App\FerreStock\DispatchService;
use App\FerreStock\Queries;
use App\Http\Controllers\Controller;
use App\Http\Requests\PickupRequest;
use App\Models\DispatchLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class PickupController extends Controller
{
    public function queue(int $location, Queries $queries): JsonResponse
    {
        return response()->json(['data' => $queries->queue($location)])->header('Cache-Control', 'no-store');
    }

    public function createBin(PickupRequest $request, int $location, BinService $bins): JsonResponse
    {
        return response()->json(['id' => $bins->create($location, $request->validated())], 201);
    }

    public function positions(int $location, int $product, BinService $bins): array
    {
        return ['data' => $bins->positions($product, $location)];
    }

    public function move(PickupRequest $request, int $location, int $product, BinService $bins): Response
    {
        $data = $request->validated();
        $bins->move($product, $location, $data['from'] ?? null, $data['to'] ?? null, $data['quantity'], $data['key']);

        return response()->noContent();
    }

    public function issue(int $id, DispatchQr $qr): JsonResponse
    {
        return response()->json(['token' => $qr->issue($id)], 201)->header('Cache-Control', 'no-store');
    }

    public function revoke(int $id, DispatchQr $qr): Response
    {
        $qr->revoke($id);

        return response()->noContent();
    }

    public function inspect(PickupRequest $request, DispatchQr $qr): array
    {
        $dispatch = $qr->inspect($request->validated('token'));

        return ['id' => $dispatch->id, 'location_id' => $dispatch->location_id, 'status' => $dispatch->status,
            'lines' => $dispatch->dispatchLines()->with('reservation', 'saleLine')->get()->map(fn (DispatchLine $line) => [
                'id' => $line->id, 'product_id' => $line->reservation->product_id, 'product' => $line->saleLine->product_name, 'pending' => DispatchService::pending($line->reservation),
            ])];
    }

    public function confirm(PickupRequest $request, DispatchQr $qr): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['delivery_id' => $qr->confirm($data['token'], $data['quantities'], $data['key'])], 201);
    }
}
