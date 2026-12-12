<?php

namespace App\FerreStock\Ai;

use App\FerreStock\Actor;
use App\FerreStock\Decimal;
use App\FerreStock\DispatchService;
use App\FerreStock\LinePricing;
use App\FerreStock\Queries;
use App\FerreStock\QuoteService;
use App\FerreStock\RuleViolation;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Catálogo cerrado de herramientas que Gemini puede pedir. Cada una delega en Queries o en los servicios de
 * negocio, valida los argumentos y verifica el rol antes de ejecutar. Gemini nunca recibe SQL ni acceso directo
 * a datos, y ninguna herramienta escribe: crear una cotización solo prepara una propuesta que el usuario debe
 * confirmar en la interfaz.
 *
 * Cada resultado tiene la forma ['data' => compacto para el modelo, 'ui' => tablas, enlaces y acciones para la pantalla].
 */
class AssistantToolRegistry
{
    private const ROLES_ALL = ['admin', 'cashier', 'warehouse'];

    private const ROLES_SALES = ['admin', 'cashier'];

    public function __construct(
        private Actor $actor,
        private Queries $queries,
        private QuoteService $quotes,
        private LinePricing $pricing,
    ) {}

    /**
     * @return array<string, array{roles: list<string>, description: string, parameters: array<string, mixed>}>
     */
    private function catalog(): array
    {
        $date = ['type' => 'string', 'description' => 'Fecha AAAA-MM-DD'];
        $location = ['type' => 'integer', 'description' => 'Identificador de la ubicación; omítelo para todas las que el usuario puede ver'];
        $product = ['type' => 'string', 'description' => 'SKU, nombre o descripción del producto, tal como lo dijo el usuario'];

        return [
            'search_products' => ['roles' => self::ROLES_ALL, 'description' => 'Busca productos por nombre, descripción, SKU, marca o categoría, incluidos términos comunes de Honduras. Si hay varias coincidencias hay que pedir una aclaración.',
                'parameters' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string', 'description' => 'Texto a buscar']], 'required' => ['query']]],
            'product_availability' => ['roles' => self::ROLES_ALL, 'description' => 'Existencias físicas, reservadas, dañadas y disponibles de un producto en cada tienda o bodega que el usuario puede ver, y si alcanza para una cantidad.',
                'parameters' => ['type' => 'object', 'properties' => ['product' => $product, 'product_id' => ['type' => 'integer', 'description' => 'Identificador si ya se conoce'], 'quantity' => ['type' => 'number', 'description' => 'Cantidad en unidades base que se quiere comprobar']]]],
            'stock_by_location' => ['roles' => self::ROLES_ALL, 'description' => 'Totales de existencias (físico, reservado, dañado, disponible y productos bajo el mínimo) por ubicación.',
                'parameters' => ['type' => 'object', 'properties' => ['location_id' => $location]]],
            'below_minimum' => ['roles' => self::ROLES_ALL, 'description' => 'Productos cuyo disponible está por debajo de su mínimo.',
                'parameters' => ['type' => 'object', 'properties' => ['location_id' => $location]]],
            'pending_dispatches' => ['roles' => self::ROLES_ALL, 'description' => 'Despachos pendientes, en preparación, listos para entregar o con entrega parcial.',
                'parameters' => ['type' => 'object', 'properties' => ['location_id' => $location, 'status' => ['type' => 'string', 'enum' => ['pending', 'preparing', 'ready', 'partial']]]]],
            'sales_summary' => ['roles' => self::ROLES_SALES, 'description' => 'Resumen de ventas entre dos fechas: bruto, reembolsos por devoluciones y cancelaciones, y neto.',
                'parameters' => ['type' => 'object', 'properties' => ['from' => $date, 'to' => $date], 'required' => ['from', 'to']]],
            'top_products' => ['roles' => self::ROLES_SALES, 'description' => 'Productos más vendidos entre dos fechas, con unidades e importes netos.',
                'parameters' => ['type' => 'object', 'properties' => ['from' => $date, 'to' => $date, 'order' => ['type' => 'string', 'enum' => ['units', 'amount']], 'limit' => ['type' => 'integer', 'description' => 'Entre 1 y 20']], 'required' => ['from', 'to']]],
            'slow_movers' => ['roles' => self::ROLES_SALES, 'description' => 'Productos con existencia y baja o nula rotación en los últimos días.',
                'parameters' => ['type' => 'object', 'properties' => ['days' => ['type' => 'integer', 'description' => 'Entre 7 y 365; por defecto 90'], 'limit' => ['type' => 'integer', 'description' => 'Entre 1 y 20']]]],
            'propose_transfer' => ['roles' => ['admin'], 'description' => 'Propone de qué ubicaciones trasladar un producto a una ubicación que está bajo su mínimo. Solo propone; no ejecuta traslados.',
                'parameters' => ['type' => 'object', 'properties' => ['product' => $product, 'product_id' => ['type' => 'integer'], 'destination_id' => ['type' => 'integer', 'description' => 'Ubicación que necesita el producto']], 'required' => ['destination_id']]],
            'propose_restock' => ['roles' => ['admin'], 'description' => 'Propone qué productos abastecer según existencias, mínimos y ventas históricas. Informa si el historial es insuficiente. Solo propone; no crea compras.',
                'parameters' => ['type' => 'object', 'properties' => ['days' => ['type' => 'integer', 'description' => 'Días de historial, 7 a 365; por defecto 30'], 'coverage_days' => ['type' => 'integer', 'description' => 'Días de cobertura deseados, 1 a 60; por defecto 14']]]],
            'prepare_quote_draft' => ['roles' => self::ROLES_SALES, 'description' => 'Prepara una propuesta de borrador de cotización con precios reales. NO crea nada: el usuario debe confirmarla con un botón. Úsala solo si el usuario pidió una cotización.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'customer' => ['type' => 'string', 'description' => 'Nombre o código del cliente; omítelo para el cliente de mostrador'],
                    'valid_days' => ['type' => 'integer', 'description' => 'Días de vigencia, 1 a 60; por defecto 7'],
                    'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'product' => $product, 'product_id' => ['type' => 'integer'], 'quantity' => ['type' => 'number'],
                        'presentation' => ['type' => 'string', 'description' => 'Código de la presentación o "base" para la unidad base'],
                    ], 'required' => ['quantity']]],
                ], 'required' => ['items']]],
        ];
    }

    /**
     * Herramientas visibles para el rol: Gemini solo conoce las que el usuario puede usar.
     *
     * @return list<array{name: string, description: string, parameters: array<string, mixed>}>
     */
    public function definitions(User $user): array
    {
        $tools = [];
        foreach ($this->catalog() as $name => $tool) {
            if (in_array($user->role, $tool['roles'], true)) {
                $tools[] = ['name' => $name, 'description' => $tool['description'], 'parameters' => $tool['parameters']];
            }
        }

        return $tools;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{data: array<string, mixed>, ui: array<string, mixed>}
     *
     * @throws AuthorizationException
     * @throws RuleViolation
     */
    public function execute(User $user, string $name, array $arguments): array
    {
        $tool = $this->catalog()[$name] ?? null;
        if ($tool === null) {
            throw new RuleViolation('La herramienta solicitada no existe.');
        }
        if (! in_array($user->role, $tool['roles'], true)) {
            throw new AuthorizationException('La herramienta no está autorizada para tu rol.');
        }
        $this->actor->authorize($tool['roles']);

        return match ($name) {
            'search_products' => $this->searchProducts($arguments),
            'product_availability' => $this->availability($arguments),
            'stock_by_location' => $this->stockByLocation($arguments),
            'below_minimum' => $this->belowMinimum($arguments),
            'pending_dispatches' => $this->pending($arguments),
            'sales_summary' => $this->salesSummary($arguments),
            'top_products' => $this->topProducts($arguments),
            'slow_movers' => $this->slowMovers($arguments),
            'propose_transfer' => $this->proposeTransfer($arguments),
            'propose_restock' => $this->proposeRestock($arguments),
            'prepare_quote_draft' => $this->prepareQuote($user, $arguments),
        };
    }

    /**
     * Crea el borrador solo tras la confirmación explícita del usuario. El token funciona como clave de
     * idempotencia: repetir la confirmación devuelve la misma cotización.
     *
     * @return array{quote_id: int, total: string}
     */
    public function confirmQuote(User $user, string $token): array
    {
        $this->actor->authorize(self::ROLES_SALES);
        $payload = Cache::get($this->quoteKey($user, $token));
        RuleViolation::ensure(is_array($payload), 'La propuesta venció o no existe. Pide la cotización otra vez.');
        $id = $this->quotes->draft($payload['customer_id'], $payload['valid_until'], $payload['lines'], null, 'assistant:'.$token);

        return ['quote_id' => $id, 'total' => (string) Quote::findOrFail($id)->total];
    }

    /** @param array<string, mixed> $arguments */
    private function searchProducts(array $arguments): array
    {
        $matches = $this->products($arguments['query'] ?? null);
        $rows = $matches->map(fn (Product $product) => $this->productRow($product))->values()->all();
        $instruction = match (count($rows)) {
            0 => 'No hay coincidencias: dilo sin inventar productos.',
            1 => 'Una sola coincidencia.',
            default => 'Hay varias coincidencias: pide al usuario que elija una antes de dar cifras.',
        };

        return [
            'data' => ['matches' => $rows, 'ambiguous' => count($rows) > 1, 'instruction' => $instruction],
            'ui' => [
                'tables' => $rows === [] ? [] : [['title' => 'Productos encontrados', 'columns' => ['SKU', 'Producto', 'Unidad', 'Precio'],
                    'rows' => array_map(fn ($row) => [$row['sku'], $row['name'], $row['unit'], $row['price'] ?? '—'], $rows)]],
                'links' => [['label' => 'Ver en inventario', 'url' => route('inventory.index', ['q' => $rows[0]['sku'] ?? ($arguments['query'] ?? '')])]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function availability(array $arguments): array
    {
        $product = $this->resolveProduct($arguments);
        if ($product instanceof Collection) {
            return $this->clarifyProduct($product);
        }
        $quantity = $arguments['quantity'] ?? null;
        $summary = $this->queries->availability($product->id, $quantity ?? '1');
        $rows = $this->queries->stock($product->id)->getCollection()->map(fn (array $row) => [
            'location_id' => $row['location_id'], 'location' => $row['location']->name,
            'physical' => $row['physical'], 'reserved' => $row['reserved'], 'damaged' => $row['damaged'], 'available' => $row['available'],
        ])->values()->all();

        return [
            'data' => ['product' => $this->productRow($product, false), 'locations' => $rows, 'total_available' => $summary['available'],
                'quantity_checked' => $quantity === null ? null : (string) $quantity, 'sufficient' => $quantity === null ? null : $summary['sufficient']],
            'ui' => [
                'tables' => [['title' => $product->sku.' · '.$product->name, 'columns' => ['Ubicación', 'Físico', 'Reservado', 'Dañado', 'Disponible'],
                    'rows' => array_map(fn ($row) => [$row['location'], $row['physical'], $row['reserved'], $row['damaged'], $row['available']], $rows)]],
                'links' => [['label' => 'Abrir inventario', 'url' => route('inventory.index', ['q' => $product->sku])]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function stockByLocation(array $arguments): array
    {
        $totals = $this->queries->stockReport($this->optionalId($arguments, 'location_id'));

        return [
            'data' => ['locations' => $totals],
            'ui' => [
                'tables' => [['title' => 'Existencias por ubicación', 'columns' => ['Ubicación', 'Productos', 'Físico', 'Reservado', 'Dañado', 'Disponible', 'Bajo mínimo'],
                    'rows' => array_map(fn ($row) => [$row['name'], $row['products'], $row['physical'], $row['reserved'], $row['damaged'], $row['available'], $row['below_minimum']], $totals)]],
                'links' => [['label' => 'Reporte de existencias', 'url' => route('reports.stock')]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function belowMinimum(array $arguments): array
    {
        $page = $this->queries->stock(location: $this->optionalId($arguments, 'location_id'), belowMinimum: true);
        $rows = $page->getCollection()->take(25)->map(fn (array $row) => [
            'sku' => $row['product']->sku, 'product' => $row['product']->name, 'location' => $row['location']->name,
            'available' => $row['available'], 'minimum' => $row['minimum'],
        ])->values()->all();

        return [
            'data' => ['total' => $page->total(), 'shown' => count($rows), 'rows' => $rows],
            'ui' => [
                'tables' => [['title' => 'Productos bajo el mínimo ('.$page->total().')', 'columns' => ['SKU', 'Producto', 'Ubicación', 'Disponible', 'Mínimo'],
                    'rows' => array_map(fn ($row) => [$row['sku'], $row['product'], $row['location'], $row['available'], $row['minimum']], $rows)]],
                'links' => [['label' => 'Reporte bajo el mínimo', 'url' => route('reports.stock', ['below_minimum' => 1])]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function pending(array $arguments): array
    {
        $status = $arguments['status'] ?? null;
        RuleViolation::ensure($status === null || in_array($status, ['pending', 'preparing', 'ready', 'partial'], true), 'Estado de despacho inválido.');
        $page = $this->queries->pending(location: $this->optionalId($arguments, 'location_id'), status: $status);
        $rows = $page->getCollection()->take(25)->map(fn (Dispatch $dispatch) => [
            'reference' => $dispatch->reference, 'turn' => $dispatch->queue_number, 'location' => $dispatch->location->name,
            'status' => Dispatch::STATUSES[$dispatch->status] ?? $dispatch->status,
            'pending_units' => $dispatch->dispatchLines->reduce(fn (string $sum, $line) => Decimal::add($sum, DispatchService::pending($line->reservation)), Decimal::ZERO),
        ])->values()->all();

        return [
            'data' => ['total' => $page->total(), 'shown' => count($rows), 'rows' => $rows],
            'ui' => [
                'tables' => [['title' => 'Despachos ('.$page->total().')', 'columns' => ['Referencia', 'Turno', 'Ubicación', 'Estado', 'Unidades pendientes'],
                    'rows' => array_map(fn ($row) => [$row['reference'], $row['turn'] ?? '—', $row['location'], $row['status'], $row['pending_units']], $rows)]],
                'links' => [['label' => 'Cola de despachos', 'url' => route('dispatches.index')]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function salesSummary(array $arguments): array
    {
        $from = $this->date($arguments, 'from');
        $to = $this->date($arguments, 'to');
        $report = $this->queries->salesReport($from, $to);

        return [
            'data' => ['from' => $from, 'to' => $to, 'sales' => $report['count'], 'gross' => $report['gross'], 'refunds_returns' => $report['refunds_returns'],
                'refunds_cancellations' => $report['refunds_cancellations'], 'refunds' => $report['refunds'], 'net' => $report['net'],
                'voided_sales' => $report['voided_count'], 'by_day' => array_slice($report['by_day'], -31), 'rules' => Queries::SALES_REPORT_RULES],
            'ui' => [
                'tables' => [['title' => "Ventas del $from al $to", 'columns' => ['Concepto', 'Importe'], 'rows' => [
                    ['Ventas confirmadas', (string) $report['count']], ['Bruto', 'L '.$report['gross']], ['Reembolsos por devoluciones', 'L '.$report['refunds_returns']],
                    ['Reembolsos por cancelaciones', 'L '.$report['refunds_cancellations']], ['Neto', 'L '.$report['net']],
                ]]],
                'links' => [['label' => 'Reporte de ventas', 'url' => route('reports.sales', ['from' => $from, 'to' => $to])]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function topProducts(array $arguments): array
    {
        $from = $this->date($arguments, 'from');
        $to = $this->date($arguments, 'to');
        $order = $arguments['order'] ?? 'units';
        RuleViolation::ensure(in_array($order, ['units', 'amount'], true), 'Ordena por units o amount.');
        $rows = $this->queries->topProducts($from, $to, $order, $this->bounded($arguments, 'limit', 1, 20, 10));

        return [
            'data' => ['from' => $from, 'to' => $to, 'order' => $order, 'rows' => array_map(fn ($row) => collect($row)->only(['rank', 'sku', 'name', 'net_units', 'gross', 'credited', 'net_amount'])->all(), $rows), 'rules' => Queries::TOP_PRODUCTS_RULES],
            'ui' => [
                'tables' => [['title' => "Productos más vendidos del $from al $to", 'columns' => ['#', 'Producto', 'Unidades netas', 'Importe neto'],
                    'rows' => array_map(fn ($row) => [$row['rank'], $row['sku'].' · '.$row['name'], $row['net_units'], 'L '.$row['net_amount']], $rows)]],
                'links' => [['label' => 'Reporte de productos', 'url' => route('reports.top-products', ['from' => $from, 'to' => $to, 'order' => $order])]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function slowMovers(array $arguments): array
    {
        $result = $this->queries->slowMovers($this->bounded($arguments, 'days', 7, 365, 90), $this->bounded($arguments, 'limit', 1, 20, 10));

        return [
            'data' => ['days' => $result['days'], 'rule' => 'Ventas netas = vendido − cancelado − devuelto; se listan productos con existencia física.',
                'rows' => array_map(fn ($row) => collect($row)->only(['sku', 'name', 'physical', 'available', 'sold_net'])->all(), $result['rows'])],
            'ui' => [
                'tables' => [['title' => 'Baja rotación en '.$result['days'].' días', 'columns' => ['Producto', 'Físico', 'Disponible', 'Vendido neto'],
                    'rows' => array_map(fn ($row) => [$row['sku'].' · '.$row['name'], $row['physical'], $row['available'], $row['sold_net']], $result['rows'])]],
                'links' => [['label' => 'Inventario', 'url' => route('inventory.index')]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function proposeTransfer(array $arguments): array
    {
        $product = $this->resolveProduct($arguments);
        if ($product instanceof Collection) {
            return $this->clarifyProduct($product);
        }
        $names = Location::pluck('name', 'id');
        $rows = array_map(
            fn ($row) => $row + ['origin' => $names[$row['origin_id']] ?? '?', 'destination' => $names[$row['destination_id']] ?? '?'],
            $this->queries->proposeTransfer($product->id, $this->id($arguments, 'destination_id')),
        );

        return [
            'data' => ['product' => $this->productRow($product, false), 'proposals' => $rows,
                'note' => $rows === [] ? 'No hay excedente en otras ubicaciones o el destino no está bajo su mínimo.' : 'Solo es una propuesta: el traslado se solicita en el módulo Traslados.'],
            'ui' => [
                'tables' => $rows === [] ? [] : [['title' => 'Propuesta de traslado de '.$product->sku, 'columns' => ['Origen', 'Destino', 'Cantidad'],
                    'rows' => array_map(fn ($row) => [$row['origin'], $row['destination'], $row['quantity']], $rows)]],
                'links' => [['label' => 'Ir a Traslados', 'url' => route('transfers.index')]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function proposeRestock(array $arguments): array
    {
        $result = $this->queries->restockProposal($this->bounded($arguments, 'days', 7, 365, 30), $this->bounded($arguments, 'coverage_days', 1, 60, 14));
        $rows = array_slice($result['rows'], 0, 20);
        $title = 'Propuesta de abastecimiento'.($result['basis']['sufficient_history'] ? '' : ' (historial insuficiente: solo hasta el mínimo)');

        return [
            'data' => ['basis' => $result['basis'], 'total_rows' => count($result['rows']),
                'rows' => array_map(fn ($row) => collect($row)->only(['sku', 'name', 'available', 'minimum', 'sold_net', 'daily_rate', 'suggested', 'reason'])->all(), $rows),
                'note' => 'Propuesta estadística simple, no una predicción. Presenta la regla y avisa si el historial es insuficiente.'],
            'ui' => [
                'tables' => [['title' => $title, 'columns' => ['Producto', 'Disponible', 'Mínimo', 'Vendido neto', 'Sugerido'],
                    'rows' => array_map(fn ($row) => [$row['sku'].' · '.$row['name'], $row['available'], $row['minimum'], $row['sold_net'], $row['suggested']], $rows)]],
                'links' => [['label' => 'Ir a Compras', 'url' => route('purchases.index')]],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments */
    private function prepareQuote(User $user, array $arguments): array
    {
        $items = $arguments['items'] ?? null;
        RuleViolation::ensure(is_array($items) && $items !== [] && count($items) <= 50, 'Indica entre uno y cincuenta productos.');

        $customer = $this->resolveCustomer($arguments['customer'] ?? null);
        if ($customer instanceof Collection) {
            return ['data' => ['clarification' => 'Hay varios clientes o ninguno con ese nombre. Pide al usuario que elija uno.',
                'options' => $customer->map(fn (Customer $row) => ['id' => $row->id, 'code' => $row->code, 'name' => $row->name])->values()->all()], 'ui' => []];
        }

        $lines = [];
        $built = [];
        foreach ($items as $item) {
            RuleViolation::ensure(is_array($item), 'Cada producto debe indicar su cantidad.');
            $product = $this->resolveProduct($item);
            if ($product instanceof Collection) {
                return $this->clarifyProduct($product);
            }
            $presentations = $product->presentations()->where('active', true)->orderBy('id')->get(['id', 'code', 'name']);
            $code = $item['presentation'] ?? ($presentations->isEmpty() ? 'base' : null);
            if ($code === null) {
                return ['data' => ['clarification' => 'Pregunta si quiere la unidad base o una presentación.', 'product' => $product->sku.' · '.$product->name,
                    'options' => [['code' => 'base', 'name' => 'Unidad base'], ...$presentations->map(fn ($p) => ['code' => $p->code, 'name' => $p->name])->all()]], 'ui' => []];
            }
            $presentation = $code === 'base' ? null : $presentations->firstWhere('code', $code);
            RuleViolation::ensure($code === 'base' || $presentation !== null, 'Presentación inválida para este producto.');
            $input = ['product_id' => $product->id, 'presentation_id' => $presentation?->id, 'quantity' => $item['quantity'] ?? null];
            $built[] = $this->pricing->build($input);
            $lines[] = $input;
        }
        $total = array_reduce($built, fn (string $sum, array $line) => bcadd($sum, $line['subtotal'], 2), '0.00');
        $validUntil = CarbonImmutable::now(Queries::REPORT_TIMEZONE)->addDays($this->bounded($arguments, 'valid_days', 1, 60, 7))->toDateString();

        $token = Str::random(40);
        Cache::put($this->quoteKey($user, $token), ['customer_id' => $customer->id, 'valid_until' => $validUntil, 'lines' => $lines],
            now()->addMinutes((int) config('assistant.limits.quote_confirmation_minutes')));
        $summary = array_map(fn ($line) => ['sku' => $line['product_sku'], 'product' => $line['product_name'], 'presentation' => $line['unit_label'],
            'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'], 'subtotal' => $line['subtotal']], $built);

        return [
            'data' => ['status' => 'pending_user_confirmation', 'created' => false, 'customer' => $customer->name, 'valid_until' => $validUntil, 'lines' => $summary, 'total' => $total,
                'instruction' => 'No se ha creado ninguna cotización. Dile al usuario que revise la propuesta y pulse el botón Confirmar.'],
            'ui' => [
                'tables' => [['title' => 'Borrador de cotización para '.$customer->name.' (vigente hasta '.$validUntil.')', 'columns' => ['Producto', 'Presentación', 'Cantidad', 'Precio', 'Subtotal'],
                    'rows' => array_map(fn ($line) => [$line['sku'].' · '.$line['product'], $line['presentation'], $line['quantity'], 'L '.$line['unit_price'], 'L '.$line['subtotal']], $summary)]],
                'actions' => [['type' => 'quote_draft', 'token' => $token, 'label' => 'Confirmar y crear borrador', 'summary' => 'Total L '.$total]],
            ],
        ];
    }

    private function quoteKey(User $user, string $token): string
    {
        return 'assistant.quote.'.$user->id.'.'.hash('sha256', $token);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return Product|Collection<int, Product>
     */
    private function resolveProduct(array $arguments): Product|Collection
    {
        if (isset($arguments['product_id'])) {
            return Product::where('active', true)->findOrFail($this->id($arguments, 'product_id'));
        }
        $matches = $this->products($arguments['product'] ?? null);

        return $matches->count() === 1 ? $matches->sole() : $matches;
    }

    /**
     * Búsqueda con sinónimos hondureños: cada palabra se amplía con sus equivalentes y todas deben aparecer
     * en SKU, nombre, descripción, marca o categoría. Si no hay coincidencia total, se ordena por palabras acertadas.
     *
     * @return Collection<int, Product>
     */
    private function products(mixed $term): Collection
    {
        RuleViolation::ensure(is_string($term) && trim($term) !== '' && mb_strlen($term) <= 190, 'Indica el nombre o SKU.');
        $term = trim($term);
        $active = Product::where('active', true);
        $exact = (clone $active)->where('sku', $term)->with('unit:id,name')->get();
        if ($exact->isNotEmpty()) {
            return $exact;
        }

        $groups = [];
        foreach (preg_split('/[\s,;]+/u', Str::lower(Str::ascii($term)), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (mb_strlen($word) < 2 || in_array($word, config('assistant.stopwords', []), true)) {
                continue;
            }
            $groups[] = array_values(array_unique([$word, ...(config('assistant.synonyms')[$word] ?? [])]));
        }
        RuleViolation::ensure($groups !== [], 'Indica el nombre o SKU.');
        $groups = array_slice($groups, 0, 6);

        $matches = fn ($query, array $variants) => $query->where(function ($group) use ($variants): void {
            foreach ($variants as $variant) {
                $like = '%'.$variant.'%';
                $group->orWhere('sku', 'like', $like)->orWhere('name', 'like', $like)->orWhere('description', 'like', $like)
                    ->orWhereHas('brand', fn ($brand) => $brand->where('name', 'like', $like))
                    ->orWhereHas('category', fn ($category) => $category->where('name', 'like', $like));
            }
        });

        $all = (clone $active)->with('unit:id,name');
        foreach ($groups as $variants) {
            $all = $matches($all, $variants);
        }
        $found = $all->orderBy('name')->limit(10)->get();
        if ($found->isNotEmpty() || count($groups) === 1) {
            return $found;
        }

        $candidates = (clone $active)->with('unit:id,name')->where(function ($any) use ($groups, $matches): void {
            foreach ($groups as $variants) {
                $any->orWhere(fn ($one) => $matches($one, $variants));
            }
        })->limit(40)->get();

        return $candidates->sortByDesc(fn (Product $product) => count(array_filter(
            $groups,
            fn ($variants) => $this->contains(Str::lower(Str::ascii($product->sku.' '.$product->name.' '.$product->description)), $variants),
        )))->take(10)->values();
    }

    /** @param list<string> $variants */
    private function contains(string $haystack, array $variants): bool
    {
        foreach ($variants as $variant) {
            if (str_contains($haystack, $variant)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Customer|Collection<int, Customer>
     */
    private function resolveCustomer(mixed $term): Customer|Collection
    {
        $active = Customer::where('active', true);
        if ($term === null || trim((string) $term) === '') {
            $counter = (clone $active)->where('kind', 'counter')->get();

            return $counter->count() === 1 ? $counter->sole() : (clone $active)->orderBy('name')->limit(10)->get();
        }
        $term = trim((string) $term);
        RuleViolation::ensure(mb_strlen($term) <= 190, 'Nombre de cliente demasiado largo.');
        $exact = (clone $active)->where(fn ($q) => $q->where('code', $term)->orWhere('name', $term))->get();
        $matches = $exact->isNotEmpty() ? $exact : (clone $active)->where('name', 'like', '%'.$term.'%')->orderBy('name')->limit(10)->get();

        return $matches->count() === 1 ? $matches->sole() : $matches;
    }

    /**
     * @param  Collection<int, Product>  $matches
     * @return array{data: array<string, mixed>, ui: array<string, mixed>}
     */
    private function clarifyProduct(Collection $matches): array
    {
        $options = $matches->map(fn (Product $product) => $this->productRow($product, false))->values()->all();

        return [
            'data' => ['clarification' => $options === [] ? 'No se encontró el producto: pide más detalles sin inventar.' : 'Hay varias coincidencias: pide al usuario que elija una por SKU.', 'options' => $options],
            'ui' => $options === [] ? [] : ['tables' => [['title' => 'Coincidencias: elige una', 'columns' => ['SKU', 'Producto'], 'rows' => array_map(fn ($row) => [$row['sku'], $row['name']], $options)]]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function productRow(Product $product, bool $price = true): array
    {
        $row = ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name, 'unit' => $product->unit?->name ?? ''];
        if ($price && in_array($this->actor->user()->role, self::ROLES_SALES, true)) {
            $row['price'] = (string) $product->price;
        }

        return $row;
    }

    /** @param array<string, mixed> $arguments */
    private function id(array $arguments, string $field): int
    {
        $id = filter_var($arguments[$field] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        RuleViolation::ensure($id !== false, "Identificador inválido para $field.");

        return $id;
    }

    /** @param array<string, mixed> $arguments */
    private function optionalId(array $arguments, string $field): ?int
    {
        return isset($arguments[$field]) ? $this->id($arguments, $field) : null;
    }

    /** @param array<string, mixed> $arguments */
    private function bounded(array $arguments, string $field, int $min, int $max, int $default): int
    {
        if (! isset($arguments[$field])) {
            return $default;
        }
        $value = filter_var($arguments[$field], FILTER_VALIDATE_INT);
        RuleViolation::ensure($value !== false, "Valor inválido para $field.");

        return max($min, min($max, $value));
    }

    /** @param array<string, mixed> $arguments */
    private function date(array $arguments, string $field): string
    {
        $value = $arguments[$field] ?? '';
        RuleViolation::ensure(is_string($value) && (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]), "Fecha inválida para $field.");

        return $value;
    }
}
