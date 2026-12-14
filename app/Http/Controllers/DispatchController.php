<?php

namespace App\Http\Controllers;

use App\FerreStock\DispatchQr;
use App\FerreStock\DispatchService;
use App\FerreStock\Queries;
use App\Http\Requests\DispatchRequest;
use App\Http\Resources\DispatchResource;
use App\Models\Delivery;
use App\Models\Dispatch;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\View\View;

class DispatchController extends Controller
{
    public function __construct(private DispatchService $dispatches) {}

    /**
     * Cola de despachos pendientes. La misma consulta alimenta la página, su parcial dinámico y la API.
     */
    public function index(DispatchRequest $request, Queries $queries): View|AnonymousResourceCollection
    {
        $rows = $queries->pending(
            $request->integer('location_id') ?: null,
            status: $request->validated('status'),
            page: $request->integer('page', 1),
            search: $request->validated('q'),
        )->withQueryString();

        if ($request->is('api/*')) {
            return DispatchResource::collection($rows);
        }
        if ($request->ajax()) {
            return view('dispatches.rows', compact('rows'));
        }

        $user = $request->user();
        abort_if($user->role === 'display', 403);
        $locations = Location::query()
            ->when($user->role === 'warehouse', fn ($q) => $q->whereHas('locationUsers', fn ($link) => $link->where('user_id', $user->id)))
            ->when($user->role === 'cashier', fn ($q) => $q->where('kind', 'store'))
            ->where('active', true)->orderBy('name')->pluck('name', 'id')->all();

        return view('dispatches.index', compact('rows', 'locations', 'user'));
    }

    public function start(Request $request, int $dispatch): RedirectResponse|JsonResponse
    {
        $this->dispatches->start($dispatch);

        return $this->changed($request, $dispatch, 'El despacho quedó en preparación.');
    }

    public function ready(Request $request, int $dispatch): RedirectResponse|JsonResponse
    {
        $this->dispatches->ready($dispatch);

        return $this->changed($request, $dispatch, 'El despacho está listo para entregar.');
    }

    /**
     * Registra una entrega parcial o final. Las cantidades van en unidades base, por línea del despacho.
     */
    public function deliver(DispatchRequest $request, int $dispatch): RedirectResponse|JsonResponse
    {
        $delivery = $this->dispatches->deliver($dispatch, $request->validated('quantities'), $request->validated('request_key'));

        return $request->is('api/*')
            ? response()->json(['delivery_id' => $delivery, 'status' => Dispatch::findOrFail($dispatch)->status], 201)
            : back()->with('status', 'Entrega registrada.');
    }

    /** Búsqueda de un despacho por el código de su ticket. */
    public function lookup(Request $request): View
    {
        abort_unless($request->user()->hasRole('admin', 'warehouse'), 403);

        return view('dispatches.validate');
    }

    /** Muestra lo pendiente sin entregar nada; la entrega se confirma aparte. */
    public function inspect(DispatchRequest $request, DispatchQr $codes): View
    {
        $code = DispatchQr::normalize($request->validated('ticket_code'));
        $dispatch = $codes->inspect($code)->load('location:id,name', 'sale.customer', 'dispatchLines.reservation', 'dispatchLines.saleLine');

        return view('dispatches.validate', compact('dispatch', 'code'));
    }

    public function confirm(DispatchRequest $request, DispatchQr $codes): RedirectResponse
    {
        $delivery = $codes->confirm($request->validated('token'), $request->validated('quantities'), $request->validated('request_key'));
        $dispatch = Delivery::findOrFail($delivery)->dispatch;

        return to_route('dispatches.lookup')
            ->with('status', 'Entrega registrada. '.Dispatch::STATUSES[$dispatch->status].'.')
            ->with('reissue', $dispatch->status === 'partial' ? $dispatch->id : null);
    }

    /**
     * Emite un código nuevo (anula el anterior) y lo muestra una sola vez en un ticket imprimible.
     * No se guarda en sesión ni en URL.
     */
    public function issueTicket(int $dispatch, DispatchQr $codes): Response
    {
        $code = $codes->issue($dispatch);

        return response()->view('dispatches.ticket', ['code' => $code, 'dispatch' => Dispatch::with('location')->findOrFail($dispatch)])
            ->header('Cache-Control', 'no-store');
    }

    public function revokeTicket(int $dispatch, DispatchQr $codes): RedirectResponse
    {
        $codes->revoke($dispatch);

        return back()->with('status', 'Código de entrega anulado.');
    }

    /**
     * Consulta pública del ticket por su identificador público: referencia, turno, estado y ubicación.
     */
    public function ticket(Request $request, string $publicId, Queries $queries): View|JsonResponse|Response
    {
        $ticket = $queries->ticket($publicId);
        abort_if($ticket === null, 404);

        if ($request->is('api/*')) {
            return response()->json(['data' => $ticket])->header('Cache-Control', 'no-store');
        }

        return response()->view('tickets.show', ['ticket' => $ticket + ['label' => Dispatch::STATUSES[$ticket['status']] ?? $ticket['status']]])
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function changed(Request $request, int $dispatch, string $message): RedirectResponse|JsonResponse
    {
        return $request->is('api/*')
            ? response()->json(['id' => $dispatch, 'status' => Dispatch::findOrFail($dispatch)->status])
            : back()->with('status', $message);
    }
}
