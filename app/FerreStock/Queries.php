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
use App\Models\SaleLine;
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
use Illuminate\Support\Facades\DB;

class Queries
{
    public const REPORT_TIMEZONE = 'America/Tegucigalpa';

    public const RESTOCK_MIN_HISTORY_DAYS = 14;

    public const RESTOCK_MIN_SALE_LINES = 5;

    /** @var list<string> */
    public const SALES_REPORT_RULES = [
        'Entran las ventas confirmadas cuya fecha de confirmación cae entre el día inicial y el final, ambos incluidos, en hora de Tegucigalpa. Los borradores no entran.',
        'Bruto: suma del total de esas ventas, sin descontar nada.',
        'Reembolsos: dinero devuelto a los pagos originales de esas ventas, aunque se haya hecho después. Se separa en devoluciones de mercancía y cancelaciones de pendientes.',
        'Neto: bruto menos reembolsos. Una devolución cuyo reembolso fue menor al valor de la mercancía solo resta lo reembolsado.',
        'Las ventas anuladas no suman al bruto ni al neto; se muestran aparte con su importe.',
        'Por método de pago: lo aplicado y lo reembolsado en el mismo método; el efectivo no incluye el cambio entregado.',
    ];

    /** @var list<string> */
    public const TOP_PRODUCTS_RULES = [
        'Entran las líneas de ventas confirmadas en el rango de fechas, con el mismo criterio del reporte de ventas. Las anuladas no entran.',
        'Unidades netas: vendidas menos canceladas y menos devueltas, en unidad base. La mercancía devuelta dañada también descuenta.',
        'Importe bruto: subtotal de las líneas. Valor acreditado: parte del subtotal que corresponde a las unidades canceladas y devueltas.',
        'El valor acreditado es proporcional y puede diferir del dinero reembolsado cuando una devolución se reembolsó por menos; el reporte de ventas usa siempre lo reembolsado.',
    ];

    /** @var list<string> */
    public const STOCK_REPORT_RULES = [
        'Una fila por ubicación activa visible para tu usuario; la bodega solo ve sus ubicaciones asignadas.',
        'Físico es lo que hay en la ubicación; reservado está comprometido con ventas o traslados; dañado no se puede vender.',
        'Disponible = físico − reservado − dañado. Bajo mínimo cuenta los productos cuyo disponible es menor a su mínimo.',
        'La mercancía en tránsito de un traslado ya salió del origen y todavía no suma al destino.',
    ];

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
        $totals = $this->salesBetween(CarbonImmutable::instance($start), CarbonImmutable::instance($end));

        return array_intersect_key($totals, array_flip(['count', 'gross', 'refunds', 'net']));
    }

    /**
     * Reporte de ventas entre dos días de Tegucigalpa, ambos incluidos. Las reglas de qué entra y cómo
     * se computan cancelaciones y devoluciones están en SALES_REPORT_RULES y se muestran en la interfaz.
     *
     * @return array{count: int, gross: string, refunds: string, refunds_returns: string, refunds_cancellations: string, net: string, voided_count: int, voided_amount: string, by_day: list<array<string, mixed>>, by_method: list<array<string, string>>}
     */
    public function salesReport(string $from, string $to): array
    {
        $this->actor->authorize(['admin', 'cashier']);
        [$start, $end] = $this->reportRange($from, $to);

        return $this->salesBetween($start, $end);
    }

    /**
     * Productos más vendidos entre dos días. Descuenta las unidades canceladas y devueltas de cada línea.
     * El valor acreditado es proporcional al subtotal de la línea; el reporte de ventas, en cambio,
     * resta el dinero realmente reembolsado.
     *
     * @return list<array<string, mixed>>
     */
    public function topProducts(string $from, string $to, string $order = 'units', int $limit = 10, ?string $search = null): array
    {
        $this->actor->authorize(['admin', 'cashier']);
        [$start, $end] = $this->reportRange($from, $to);
        [$start, $end] = [$start->setTimezone(config('app.timezone')), $end->setTimezone(config('app.timezone'))];
        $payments = app(Payments::class);
        $products = [];
        SaleLine::whereHas('sale', fn ($sale) => $sale->where('status', 'confirmed')->where('confirmed_at', '>=', $start)->where('confirmed_at', '<', $end))
            ->when($search !== null && $search !== '', fn ($q) => $q->where(fn ($match) => $match->where('product_sku', 'like', '%'.$search.'%')->orWhere('product_name', 'like', '%'.$search.'%')))
            ->chunkById(500, function ($lines) use (&$products, $payments): void {
                $returned = [];
                $details = DB::table('sales_return_lines as r')
                    ->join('delivery_lines as d', 'd.id', '=', 'r.delivery_line_id')
                    ->join('dispatch_lines as dl', 'dl.id', '=', 'd.dispatch_line_id')
                    ->whereIn('dl.sale_line_id', $lines->pluck('id'))->whereNull('r.deleted_at')
                    ->get(['dl.sale_line_id', 'r.quantity']);
                foreach ($details as $detail) {
                    $returned[$detail->sale_line_id] = Decimal::add($returned[$detail->sale_line_id] ?? '0', (string) $detail->quantity);
                }
                foreach ($lines as $line) {
                    $row = $products[$line->product_id] ??= [
                        'product_id' => $line->product_id, 'sku' => $line->product_sku, 'name' => $line->product_name,
                        'sold' => '0.0000', 'cancelled' => '0.0000', 'returned' => '0.0000', 'net_units' => '0.0000',
                        'gross' => '0.00', 'credited' => '0.00', 'net_amount' => '0.00',
                    ];
                    $back = $returned[$line->id] ?? '0';
                    $undone = Decimal::add((string) $line->cancelled, $back);
                    $row['sold'] = Decimal::add($row['sold'], (string) $line->base_quantity);
                    $row['cancelled'] = Decimal::add($row['cancelled'], (string) $line->cancelled);
                    $row['returned'] = Decimal::add($row['returned'], $back);
                    $row['gross'] = bcadd($row['gross'], (string) $line->subtotal, 2);
                    if (bccomp($undone, '0', 4) > 0 && bccomp((string) $line->base_quantity, '0', 4) > 0) {
                        $row['credited'] = bcadd($row['credited'], $payments->credit((string) $line->subtotal, (string) $line->base_quantity, '0', $undone), 2);
                    }
                    $products[$line->product_id] = $row;
                }
            });
        foreach ($products as &$row) {
            $row['net_units'] = Decimal::sub($row['sold'], Decimal::add($row['cancelled'], $row['returned']));
            $row['net_amount'] = bcsub($row['gross'], $row['credited'], 2);
        }
        unset($row);
        $key = $order === 'amount' ? 'net_amount' : 'net_units';
        usort($products, fn (array $a, array $b) => bccomp($b[$key], $a[$key], 4) ?: strcmp($a['sku'], $b['sku']));
        $rows = [];
        foreach (array_slice($products, 0, $limit) as $index => $row) {
            $rows[] = ['rank' => $index + 1] + $row;
        }

        return $rows;
    }

    /**
     * Existencias por ubicación con totales de cada una. El detalle por producto sale de stock().
     *
     * @return list<array<string, mixed>>
     */
    public function stockReport(?int $location = null, bool $belowMinimum = false, ?string $search = null): array
    {
        $user = $this->actor->authorize(['admin', 'cashier', 'warehouse'], $location);
        $places = Location::where('active', true)->when($location, fn ($q) => $q->whereKey($location))
            ->when($user->role === 'warehouse', fn ($q) => $q->whereIn('id', $this->assignedLocations($user)))
            ->orderBy('name')->get(['id', 'name', 'kind'])
            ->mapWithKeys(fn (Location $place) => [$place->id => [
                'location_id' => $place->id, 'name' => $place->name, 'kind' => $place->kind, 'products' => 0,
                'physical' => '0.0000', 'reserved' => '0.0000', 'damaged' => '0.0000', 'available' => '0.0000', 'below_minimum' => 0,
            ]])->all();
        Stock::whereIn('location_id', array_keys($places))
            ->whereHas('product', fn ($q) => $q->whereNull('deleted_at')->where('active', true)
                ->when($search !== null && $search !== '', fn ($products) => $products->where(fn ($group) => $group->where('sku', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'))))
            ->when($belowMinimum, fn ($q) => $q->whereRaw('physical - reserved - damaged < minimum'))
            ->lazyById()->each(function (Stock $balance) use (&$places): void {
                $row = &$places[$balance->location_id];
                $available = Inventory::available($balance);
                $row['products']++;
                foreach (['physical', 'reserved', 'damaged'] as $field) {
                    $row[$field] = Decimal::add($row[$field], (string) $balance->$field);
                }
                $row['available'] = Decimal::add($row['available'], $available);
                $row['below_minimum'] += bccomp((string) $balance->minimum, $available, 4) > 0 ? 1 : 0;
            });

        return array_values($places);
    }

    /**
     * Productos con existencia y poca o ninguna venta neta en los últimos días. Reglas verificables:
     * ventas netas = vendido − cancelado − devuelto de las ventas confirmadas del periodo.
     *
     * @return array{days: int, rows: list<array<string, mixed>>}
     */
    public function slowMovers(int $days = 90, int $limit = 10): array
    {
        $user = $this->actor->authorize(['admin', 'cashier']);
        $days = max(7, min(365, $days));
        $to = CarbonImmutable::now(self::REPORT_TIMEZONE);
        $sold = collect($this->topProducts($to->subDays($days - 1)->toDateString(), $to->toDateString(), 'units', PHP_INT_MAX))->keyBy('product_id');
        $stock = [];
        Stock::whereHas('product', fn ($q) => $q->whereNull('deleted_at')->where('active', true))
            ->whereHas('location', fn ($q) => $q->whereNull('deleted_at')->where('active', true))
            ->with('product:id,sku,name')->lazyById()->each(function (Stock $balance) use (&$stock): void {
                $row = $stock[$balance->product_id] ??= ['product_id' => $balance->product_id, 'sku' => $balance->product->sku, 'name' => $balance->product->name, 'physical' => '0.0000', 'available' => '0.0000'];
                $row['physical'] = Decimal::add($row['physical'], (string) $balance->physical);
                $row['available'] = Decimal::add($row['available'], Inventory::available($balance));
                $stock[$balance->product_id] = $row;
            });
        $rows = collect($stock)->filter(fn (array $row) => bccomp($row['physical'], '0', 4) > 0)
            ->map(fn (array $row) => $row + ['sold_net' => $sold[$row['product_id']]['net_units'] ?? '0.0000'])
            ->sort(fn (array $a, array $b) => bccomp($a['sold_net'], $b['sold_net'], 4) ?: bccomp($b['physical'], $a['physical'], 4) ?: strcmp($a['sku'], $b['sku']))
            ->take(max(1, min(50, $limit)))->values()->all();

        return ['days' => $days, 'rows' => $rows];
    }

    /**
     * Propuesta de abastecimiento con reglas estadísticas simples y comprobables:
     * objetivo = mínimo + venta diaria promedio × días de cobertura; sugerido = objetivo − disponible.
     * Con poco historial no se proyectan ventas: solo se repone hasta el mínimo y se indica.
     *
     * @return array{basis: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function restockProposal(int $days = 30, int $coverageDays = 14): array
    {
        $this->actor->authorize(['admin']);
        $days = max(7, min(365, $days));
        $coverageDays = max(1, min(60, $coverageDays));
        $now = CarbonImmutable::now(self::REPORT_TIMEZONE);
        $first = Sale::where('status', 'confirmed')->min('confirmed_at');
        $history = $first === null ? 0 : max(1, (int) CarbonImmutable::parse($first)->diffInDays($now) + 1);
        $window = min($days, max($history, 1));
        $lines = SaleLine::whereHas('sale', fn ($sale) => $sale->where('status', 'confirmed')->where('confirmed_at', '>=', $now->subDays($days - 1)->startOfDay()->setTimezone(config('app.timezone'))))->count();
        $enough = $history >= self::RESTOCK_MIN_HISTORY_DAYS && $lines >= self::RESTOCK_MIN_SALE_LINES;
        $sold = collect($this->topProducts($now->subDays($days - 1)->toDateString(), $now->toDateString(), 'units', PHP_INT_MAX))->keyBy('product_id');

        $totals = [];
        Stock::whereHas('product', fn ($q) => $q->whereNull('deleted_at')->where('active', true))
            ->whereHas('location', fn ($q) => $q->whereNull('deleted_at')->where('active', true))
            ->with('product:id,sku,name')->lazyById()->each(function (Stock $balance) use (&$totals): void {
                $row = $totals[$balance->product_id] ??= ['product_id' => $balance->product_id, 'sku' => $balance->product->sku, 'name' => $balance->product->name, 'available' => '0.0000', 'minimum' => '0.0000'];
                $row['available'] = Decimal::add($row['available'], Inventory::available($balance));
                $row['minimum'] = Decimal::add($row['minimum'], (string) $balance->minimum);
                $totals[$balance->product_id] = $row;
            });

        $rows = [];
        foreach ($totals as $row) {
            $net = $sold[$row['product_id']]['net_units'] ?? '0.0000';
            $rate = $enough ? bcdiv($net, (string) $window, 6) : null;
            $target = $rate === null ? $row['minimum'] : bcadd($row['minimum'], bcmul($rate, (string) $coverageDays, 6), 6);
            $missing = bcsub($target, $row['available'], 6);
            if (bccomp($missing, '0', 4) <= 0) {
                continue;
            }
            $suggested = bcdiv((string) ceil((float) $missing * 10000), '10000', 4);
            $rows[] = $row + [
                'sold_net' => $net, 'daily_rate' => $rate === null ? null : bcadd($rate, '0', 4), 'target' => bcadd($target, '0', 4), 'suggested' => $suggested,
                'reason' => bccomp($row['available'], $row['minimum'], 4) < 0 ? 'Disponible bajo el mínimo' : 'Cobertura insuficiente según ventas recientes',
            ];
        }
        usort($rows, fn (array $a, array $b) => bccomp($b['suggested'], $a['suggested'], 4) ?: strcmp($a['sku'], $b['sku']));

        return [
            'basis' => [
                'sufficient_history' => $enough, 'history_days' => $history, 'sale_lines' => $lines, 'days_used' => $window, 'coverage_days' => $coverageDays,
                'rule' => $enough
                    ? 'Sugerido = mínimo + venta diaria promedio × días de cobertura − disponible.'
                    : 'Historial insuficiente (se requieren al menos '.self::RESTOCK_MIN_HISTORY_DAYS.' días y '.self::RESTOCK_MIN_SALE_LINES.' líneas vendidas): solo se repone hasta el mínimo, sin proyectar ventas.',
            ],
            'rows' => array_slice($rows, 0, 50),
        ];
    }

    /**
     * @return array{count: int, gross: string, refunds: string, refunds_returns: string, refunds_cancellations: string, net: string, voided_count: int, voided_amount: string, by_day: list<array<string, mixed>>, by_method: list<array<string, string>>}
     */
    private function salesBetween(CarbonImmutable $start, CarbonImmutable $end): array
    {
        // Las fechas se guardan en la zona de la aplicación; los límites se convierten antes de consultar.
        $start = $start->setTimezone(config('app.timezone'));
        $end = $end->setTimezone(config('app.timezone'));
        $zero = '0.00';
        $totals = ['count' => 0, 'gross' => $zero, 'refunds_returns' => $zero, 'refunds_cancellations' => $zero, 'voided_count' => 0, 'voided_amount' => $zero];
        $days = [];
        $methods = [];
        $sales = Sale::whereIn('status', ['confirmed', 'voided'])->where('confirmed_at', '>=', $start)->where('confirmed_at', '<', $end);
        foreach ($sales->with('payments.refunds')->lazyById() as $sale) {
            if ($sale->status === 'voided') {
                $totals['voided_count']++;
                $totals['voided_amount'] = bcadd($totals['voided_amount'], (string) $sale->total, 2);

                continue;
            }
            $day = $sale->confirmed_at->setTimezone(self::REPORT_TIMEZONE)->toDateString();
            $days[$day] ??= ['date' => $day, 'count' => 0, 'gross' => $zero, 'refunds' => $zero];
            $totals['count']++;
            $days[$day]['count']++;
            $totals['gross'] = bcadd($totals['gross'], (string) $sale->total, 2);
            $days[$day]['gross'] = bcadd($days[$day]['gross'], (string) $sale->total, 2);
            foreach ($sale->payments as $payment) {
                $methods[$payment->method] ??= ['method' => $payment->method, 'applied' => $zero, 'refunds' => $zero];
                $methods[$payment->method]['applied'] = bcadd($methods[$payment->method]['applied'], (string) $payment->applied, 2);
                foreach ($payment->refunds as $refund) {
                    $kind = $refund->sales_return_id !== null ? 'refunds_returns' : 'refunds_cancellations';
                    $totals[$kind] = bcadd($totals[$kind], (string) $refund->amount, 2);
                    $days[$day]['refunds'] = bcadd($days[$day]['refunds'], (string) $refund->amount, 2);
                    $methods[$payment->method]['refunds'] = bcadd($methods[$payment->method]['refunds'], (string) $refund->amount, 2);
                }
            }
        }
        ksort($days);
        ksort($methods);
        $refunds = bcadd($totals['refunds_returns'], $totals['refunds_cancellations'], 2);

        return $totals + [
            'refunds' => $refunds,
            'net' => bcsub($totals['gross'], $refunds, 2),
            'by_day' => array_values(array_map(fn (array $day) => $day + ['net' => bcsub($day['gross'], $day['refunds'], 2)], $days)),
            'by_method' => array_values(array_map(fn (array $method) => $method + ['net' => bcsub($method['applied'], $method['refunds'], 2)], $methods)),
        ];
    }

    /**
     * Convierte dos días inclusivos de Tegucigalpa en el intervalo [inicio, fin) que usan las consultas.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function reportRange(string $from, string $to): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $from, self::REPORT_TIMEZONE);
        $last = CarbonImmutable::createFromFormat('!Y-m-d', $to, self::REPORT_TIMEZONE);
        RuleViolation::ensure($start !== false && $last !== false && $start <= $last, 'Indica un rango de fechas válido.');

        return [$start, $last->addDay()];
    }

    /** @return list<array{number:int,status:string,location:string,reference?:string,time?:string}> */
    public function queue(int $location, bool $forDisplay = false): array
    {
        return Dispatch::where('location_id', $location)->where('queue_date', now('America/Tegucigalpa')->toDateString())
            ->whereNotNull('queue_number')->whereIn('status', ['pending', 'preparing', 'ready', 'partial'])
            ->whereHas('location', fn ($q) => $q->whereNull('deleted_at')->where('active', true))
            ->with('location:id,name')->orderBy('queue_number')->get()
            ->map(fn (Dispatch $dispatch) => [
                'number' => $dispatch->queue_number,
                'status' => $dispatch->status,
                'location' => $dispatch->location->name,
                ...($forDisplay ? [
                    'reference' => $dispatch->reference,
                    'time' => $dispatch->created_at->timezone('America/Tegucigalpa')->format('H:i'),
                ] : []),
            ])->all();
    }

    public function ticket(string $publicId): ?array
    {
        if (! preg_match('/^[a-f0-9]{48}$/D', $publicId)) {
            return null;
        }

        $dispatch = Dispatch::where('public_id', $publicId)->with('location:id,name')->first(['location_id', 'reference', 'status', 'queue_number']);

        return $dispatch === null ? null : [
            'reference' => $dispatch->reference, 'status' => $dispatch->status,
            'location' => $dispatch->location->name, 'number' => $dispatch->queue_number,
        ];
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
        $admin = $user->isAdmin();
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

        return Sale::whereIn('status', ['confirmed', 'voided'])->with(['customer:id,name', 'saleLines:id,sale_id,base_quantity,delivered,cancelled'])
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
