<?php

namespace App\FerreStock;

use App\Models\Adjustment;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Movement;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductProvider;
use App\Models\Provider;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class Queries
{
    /** @var array<int, list<int>> */
    private array $assignments = [];

    public function __construct(private Actor $actor) {}

    public function catalog(string $module, ?string $search = null, ?bool $active = null, int $page = 1, bool $trash = false, ?string $kind = null, array $filters = []): LengthAwarePaginator
    {
        [$model, $code, $roles] = match ($module) {
            'presentaciones' => [Presentation::class, 'code', ['admin', 'cashier', 'warehouse']],
            'products', 'productos' => [Product::class, 'sku', ['admin', 'cashier', 'warehouse']],
            'customers', 'clientes' => [Customer::class, 'code', ['admin', 'cashier']],
            'unidades' => [Unit::class, 'code', ['admin', 'cashier', 'warehouse']],
            'categorias' => [Category::class, 'code', ['admin', 'cashier', 'warehouse']],
            'marcas' => [Brand::class, 'code', ['admin', 'cashier', 'warehouse']],
            'locations', 'ubicaciones' => [Location::class, 'code', ['admin', 'cashier', 'warehouse']],
            'providers', 'proveedores' => [Provider::class, 'code', ['admin']],
            'producto-proveedor' => [ProductProvider::class, 'supplier_sku', ['admin']],
            default => throw new RuleViolation('Módulo desconocido.'),
        };
        $user = $this->actor->authorize($trash ? ['admin'] : $roles);
        $query = $trash ? $model::onlyTrashed() : $model::query();
        if ($model === Location::class) {
            $this->limitLocations($query, $user, null, 'id');
            $query->when($kind !== null, fn ($q) => $q->where('kind', $kind));
        }

        if ($module === 'productos') {
            $query->with(['unit', 'category', 'brand'])
                ->when(isset($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
                ->when(isset($filters['brand_id']), fn ($q) => $q->where('brand_id', $filters['brand_id']));
        }
        if ($model === Customer::class) {
            $query->when($kind !== null, fn ($q) => $q->where('kind', $kind));
        }
        if ($model === ProductProvider::class) {
            $query->with(['product', 'provider'])
                ->when(isset($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']))
                ->when(isset($filters['provider_id']), fn ($q) => $q->where('provider_id', $filters['provider_id']));
        }
        if ($model === Presentation::class) {
            $query->with('product')
                ->when(isset($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']));
        }

        return $query->when($active !== null && $model !== ProductProvider::class, fn ($q) => $q->where('active', $active))
            ->when($search !== null && $search !== '', function (Builder $q) use ($code, $search, $model): void {
                $pattern = '%'.$search.'%';
                $q->where(function (Builder $group) use ($code, $pattern, $model): void {
                    $group->where($code, 'like', $pattern);
                    if ($model === ProductProvider::class) {
                        $group->orWhereHas('provider', fn (Builder $provider) => $provider->where(
                            fn (Builder $matches) => $matches->where('code', 'like', $pattern)->orWhere('name', 'like', $pattern),
                        ));
                    } else {
                        $group->orWhere('name', 'like', $pattern);
                    }
                    if ($model === Customer::class || $model === Provider::class) {
                        $group->orWhere('tax_id', 'like', $pattern)->orWhere('email', 'like', $pattern);
                    }
                    if (in_array($model, [Presentation::class, ProductProvider::class], true)) {
                        $group->orWhereHas('product', fn (Builder $product) => $product->where(
                            fn (Builder $matches) => $matches->where('sku', 'like', $pattern)->orWhere('name', 'like', $pattern),
                        ));
                    }
                });
            })->orderBy('id')->paginate(25, ['*'], 'page', $page);
    }

    public function sales(?int $number = null, ?string $status = null, int $page = 1): LengthAwarePaginator
    {
        $this->actor->authorize(['admin', 'cashier']);

        return Sale::with('customer')->when($number, fn ($q) => $q->whereKey($number))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(25, ['*'], 'page', $page);
    }

    public function pending(?int $location = null, ?string $reference = null, ?string $status = null, int $page = 1, ?string $search = null): LengthAwarePaginator
    {
        $user = $this->actor->authorize(['admin', 'cashier', 'warehouse'], $location);
        $query = Dispatch::whereIn('status', ['pending', 'preparing', 'ready', 'partial'])
            ->whereHas('location', fn ($q) => $q->whereNull('deleted_at')->where('active', true))
            ->with(['location:id,name,kind', 'dispatchLines.reservation', 'dispatchLines.saleLine']);
        $this->limitLocations($query, $user, $location);
        if ($user->role === 'cashier') {
            $query->whereHas('location', fn ($q) => $q->where('kind', 'store'));
        }

        return $query->when($reference, fn ($q) => $q->where('reference', $reference))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== null && $search !== '', fn ($q) => $q->where(fn ($group) => $group
                ->where('reference', 'like', '%'.$search.'%')
                ->when(ctype_digit($search), fn ($numeric) => $numeric->orWhere('queue_number', (int) $search)->orWhere('sale_id', (int) $search))))
            ->orderBy('id')->paginate(25, ['*'], 'page', $page);
    }

    public function stock(?int $product = null, ?int $location = null, bool $belowMinimum = false, int $page = 1, ?string $search = null): LengthAwarePaginator
    {
        $user = $this->actor->authorize(['admin', 'cashier', 'warehouse'], $location);
        $query = Stock::with(['product:id,name,sku', 'location:id,name'])->whereHas('product', fn ($q) => $q->whereNull('deleted_at')->where('active', true)
            ->when($search !== null && $search !== '', fn ($products) => $products->where(fn ($group) => $group->where('sku', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'))))
            ->whereHas('location', fn ($q) => $q->whereNull('deleted_at')->where('active', true));
        $this->limitLocations($query, $user, $location);

        return $query->when($product, fn ($q) => $q->where('product_id', $product))
            ->when($belowMinimum, fn ($q) => $q->whereRaw('physical - reserved - damaged < minimum'))
            ->orderBy('id')->paginate(25, ['*'], 'page', $page)
            ->through(fn (Stock $balance) => $balance->only(['product_id', 'location_id', 'physical', 'reserved', 'damaged', 'minimum'])
                + ['available' => Inventory::available($balance), 'product' => $balance->product, 'location' => $balance->location]);
    }

    public function movements(?int $product, ?int $location, int $page = 1, ?string $search = null): LengthAwarePaginator
    {
        $user = $this->actor->authorize(['admin', 'cashier', 'warehouse'], $location);
        $query = Movement::with(['product:id,name,sku', 'location:id,name'])
            ->select('movements.*')->addSelect(['reason' => Adjustment::withTrashed()->select('reason')
            ->whereColumn('adjustments.id', 'movements.origin_id')->where('movements.origin_type', (new Adjustment)->getMorphClass())])
            ->when($product, fn ($q) => $q->where('product_id', $product))
            ->when($search !== null && $search !== '', fn ($q) => $q->whereHas('product', fn ($p) => $p->where(fn ($match) => $match->where('sku', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'))));
        $this->limitLocations($query, $user, $location);

        return $query->latest('id')->paginate(25, ['*'], 'page', $page);
    }

    public function availability(int $product, mixed $quantity): array
    {
        $user = $this->actor->authorize(['admin', 'cashier', 'warehouse']);
        Catalog::active(Product::class, $product);
        $wanted = app(Inventory::class)->quantity($product, $quantity);
        $totals = [];
        $total = Decimal::ZERO;
        $locations = Location::where('locations.active', true)
            ->leftJoin('stocks', function (JoinClause $join) use ($product) {
                $join->on('locations.id', '=', 'stocks.location_id')->where('stocks.product_id', $product)->whereNull('stocks.deleted_at');
            })
            ->select('locations.id', 'locations.code')
            ->selectRaw('COALESCE(stocks.physical - stocks.reserved - stocks.damaged, 0) AS available');
        $this->limitLocations($locations, $user, null, 'locations.id');
        foreach ($locations->orderBy('locations.id')->cursor() as $location) {
            $available = bcadd((string) $location->available, '0', 4);
            $totals[] = ['location_id' => $location->id, 'code' => $location->code, 'available' => $available];
            $total = Decimal::add($total, $available);
        }

        return ['product_id' => $product, 'locations' => $totals, 'available' => $total, 'sufficient' => Decimal::atLeast($total, $wanted)];
    }

    public function proposeTransfer(int $product, int $destination): array
    {
        $this->actor->authorize(['admin']);
        Catalog::active(Location::class, $destination);
        $availability = $this->availability($product, '1');
        $inventory = app(Inventory::class);
        $balance = $inventory->balance($product, $destination);
        $missing = Decimal::sub($balance->minimum, Inventory::available($balance));
        $proposals = [];
        foreach ($availability['locations'] as $location) {
            if ($location['location_id'] === $destination || bccomp($missing, '0', 4) <= 0) {
                continue;
            }
            $origin = $inventory->balance($product, $location['location_id']);
            $excess = Decimal::sub($location['available'], $origin->minimum);
            if (bccomp($excess, '0', 4) > 0) {
                $quantity = Decimal::atLeast($excess, $missing) ? $missing : $excess;
                $proposals[] = ['product_id' => $product, 'origin_id' => $origin->location_id, 'destination_id' => $destination, 'quantity' => $quantity];
                $missing = Decimal::sub($missing, $quantity);
            }
        }

        return $proposals;
    }

    public function salesSummary(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $this->actor->authorize(['admin', 'cashier']);
        RuleViolation::ensure($start < $end, 'El final debe ser posterior al inicio.');
        $start = CarbonImmutable::instance($start)->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::instance($end)->setTimezone(config('app.timezone'));
        $count = 0;
        $gross = $refunds = '0.00';
        $sales = Sale::where('status', 'confirmed')->where('confirmed_at', '>=', $start)->where('confirmed_at', '<', $end);
        foreach ($sales->with('payments.refunds')->lazyById() as $sale) {
            $count++;
            $gross = bcadd($gross, $sale->total, 2);
            foreach ($sale->payments as $payment) {
                foreach ($payment->refunds as $refund) {
                    $refunds = bcadd($refunds, $refund->amount, 2);
                }
            }
        }

        return ['count' => $count, 'gross' => $gross, 'refunds' => $refunds, 'net' => bcsub($gross, $refunds, 2)];
    }

    /** @return list<array{number:int,status:string,location:string}> */
    public function queue(int $location): array
    {
        return Dispatch::where('location_id', $location)->where('queue_date', now('America/Tegucigalpa')->toDateString())
            ->whereNotNull('queue_number')->whereIn('status', ['pending', 'preparing', 'ready', 'partial'])
            ->whereHas('location', fn ($q) => $q->whereNull('deleted_at')->where('active', true))
            ->with('location:id,name')->orderBy('queue_number')->get()
            ->map(fn (Dispatch $dispatch) => ['number' => $dispatch->queue_number, 'status' => $dispatch->status, 'location' => $dispatch->location->name])->all();
    }

    public function ticket(string $publicId): ?array
    {
        if (! preg_match('/^[a-f0-9]{48}$/D', $publicId)) {
            return null;
        }

        return Dispatch::where('public_id', $publicId)->first(['reference', 'status'])?->only(['reference', 'status']);
    }

    /**
     * Traslados visibles para el usuario: el administrador ve todos y la bodega solo los que
     * salen de, o llegan a, sus ubicaciones asignadas.
     */
    public function transfers(?int $location = null, ?string $status = null, int $page = 1, ?string $search = null): LengthAwarePaginator
    {
        $user = $this->actor->authorize(['admin', 'warehouse'], $location);
        $query = Transfer::with(['origin:id,name,kind', 'destination:id,name,kind', 'transferLines.product:id,name,sku']);
        if ($user->role === 'warehouse') {
            $assigned = $this->assignedLocations($user);
            $query->where(fn ($visible) => $visible->whereIn('origin_id', $assigned)->orWhereIn('destination_id', $assigned));
        }

        return $query
            ->when($location, fn ($q) => $q->where(fn ($match) => $match->where('origin_id', $location)->orWhere('destination_id', $location)))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== null && $search !== '', fn ($q) => $q->where(fn ($group) => $group
                ->when(ctype_digit($search), fn ($numeric) => $numeric->orWhere('id', (int) $search))
                ->orWhereHas('transferLines.product', fn ($product) => $product->where('sku', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'))))
            ->latest('id')->paginate(25, ['*'], 'page', $page);
    }

    public function transfer(int $id): Transfer
    {
        $user = $this->actor->authorize(['admin', 'warehouse']);
        $transfer = Transfer::with(['origin:id,name,kind', 'destination:id,name,kind', 'transferLines.product:id,name,sku',
            'transferReceipts.location:id,name', 'transferReceipts.transferReceiptLines'])->findOrFail($id);
        if ($user->role === 'warehouse') {
            $assigned = $this->assignedLocations($user);
            if (! in_array($transfer->origin_id, $assigned, true) && ! in_array($transfer->destination_id, $assigned, true)) {
                throw new AuthorizationException('El traslado no pertenece a tus ubicaciones.');
            }
        }

        return $transfer;
    }

    /**
     * Acciones que el usuario puede ejecutar sobre el traslado: el origen prepara y despacha, el destino
     * recibe, y solo el administrador solicita, cancela o resuelve diferencias por retorno o pérdida.
     *
     * @return array{prepare: bool, ship: bool, receive: bool, return: bool, loss: bool, cancel: bool}
     */
    public function transferActions(Transfer $transfer, User $user): array
    {
        $admin = $user->role === 'admin';
        $assigned = $this->assignedLocations($user);
        $atOrigin = $admin || in_array($transfer->origin_id, $assigned, true);
        $atDestination = $admin || in_array($transfer->destination_id, $assigned, true);
        $inTransit = in_array($transfer->status, ['dispatched', 'partial'], true);

        return [
            'prepare' => $transfer->status === 'requested' && $atOrigin,
            'ship' => $transfer->status === 'preparing' && $atOrigin,
            'receive' => $inTransit && $atDestination,
            'return' => $inTransit && $admin,
            'loss' => $inTransit && $admin,
            'cancel' => in_array($transfer->status, ['requested', 'preparing'], true) && $admin,
        ];
    }

    /**
     * @return list<int>
     */
    private function assignedLocations(User $user): array
    {
        return $this->assignments[$user->id] ??= LocationUser::where('user_id', $user->id)->pluck('location_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Ventas confirmadas o anuladas para consultar y ajustar. Disponible para administración y caja.
     */
    public function confirmedSales(?string $status = null, int $page = 1, ?string $search = null): LengthAwarePaginator
    {
        $this->actor->authorize(['admin', 'cashier']);

        return Sale::whereIn('status', ['confirmed', 'voided'])->with('customer:id,name')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== null && $search !== '', fn ($q) => $q->where(fn ($group) => $group
                ->when(ctype_digit($search), fn ($numeric) => $numeric->orWhere('id', (int) $search))
                ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$search.'%'))))
            ->latest('id')->paginate(25, ['*'], 'page', $page);
    }

    /**
     * Venta con reservas, entregas, devoluciones, cancelaciones y pagos con sus reembolsos.
     */
    public function sale(int $id): Sale
    {
        $this->actor->authorize(['admin', 'cashier']);

        return Sale::whereIn('status', ['confirmed', 'voided'])->with([
            'customer:id,name',
            'saleLines.reservations.location:id,name',
            'dispatches.location:id,name',
            'dispatches.deliveries.deliveryLines.dispatchLine',
            'dispatches.deliveries.deliveryLines.salesReturnLines',
            'dispatches.deliveries.salesReturns.location:id,name',
            'dispatches.deliveries.salesReturns.salesReturnLines',
            'dispatches.deliveries.salesReturns.refunds',
            'payments.refunds',
            'cancellations.cancellationLines',
            'cancellations.refunds',
        ])->findOrFail($id);
    }

    private function limitLocations(Builder $query, User $user, ?int $location, string $column = 'location_id'): void
    {
        if ($location !== null) {
            $query->where($column, $location);
        }
        if ($user->role === 'warehouse') {
            $query->whereIn($column, LocationUser::where('user_id', $user->id)->select('location_id'));
        }
    }
}
