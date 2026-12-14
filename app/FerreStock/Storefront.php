<?php

namespace App\FerreStock;

use App\Models\Customer;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Stock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\URL;

/**
 * Catálogo público y solicitudes de cotización. Los precios y las cantidades se validan con
 * las mismas reglas que una cotización hecha en caja.
 */
class Storefront
{
    public const MAX_LINES = 50;

    /** @var array<string, string> */
    public const AVAILABILITY = ['available' => 'Disponible', 'low' => 'Pocas unidades', 'out' => 'Agotado'];

    public function __construct(private LinePricing $pricing, private Operation $operations, private QuoteService $quotes, private Catalog $catalog, private Actor $actor) {}

    public function products(?string $search, ?int $category, ?int $brand, int $page = 1): LengthAwarePaginator
    {
        return Product::query()
            ->where('active', true)
            ->whereHas('unit', fn (Builder $unit) => $unit->where('active', true))
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', "%$search%")->orWhere('sku', 'like', "%$search%")->orWhere('description', 'like', "%$search%")))
            ->when($category, fn (Builder $query) => $query->where('category_id', $category))
            ->when($brand, fn (Builder $query) => $query->where('brand_id', $brand))
            ->with(['category', 'brand', 'unit', 'stocks' => fn ($stocks) => $stocks->whereHas('location', fn (Builder $location) => $location->where('active', true))])
            ->orderBy('name')->orderBy('id')
            ->paginate(24, ['*'], 'page', $page);
    }

    /**
     * El público solo ve el nivel de existencias, nunca las cantidades.
     */
    public function availability(Product $product): string
    {
        $available = $minimum = Decimal::ZERO;
        foreach ($product->stocks as $stock) {
            /** @var Stock $stock */
            $available = Decimal::add($available, Inventory::available($stock));
            $minimum = Decimal::add($minimum, $stock->minimum);
        }

        return match (true) {
            bccomp($available, '0', 4) <= 0 => 'out',
            bccomp($available, $minimum, 4) <= 0 => 'low',
            default => 'available',
        };
    }

    /**
     * @return array{product_id: int, sku: string, name: string, unit: string, quantity: string, unit_price: string, subtotal: string}
     */
    public function line(int $product, mixed $quantity): array
    {
        $line = $this->pricing->build(['product_id' => $product, 'quantity' => $quantity]);

        return [
            'product_id' => $line['product_id'], 'sku' => $line['product_sku'], 'name' => $line['product_name'],
            'unit' => $line['unit_label'], 'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'], 'subtotal' => $line['subtotal'],
        ];
    }

    /**
     * @param  list<array{subtotal: string}>  $lines
     */
    public function total(array $lines): string
    {
        return $this->pricing->total(array_map(fn (array $line) => (object) $line, $lines));
    }

    /**
     * @param  list<array{product_id: int|string, quantity: int|string}>  $items
     */
    public function request(string $name, string $phone, ?string $note, array $items): QuoteRequest
    {
        RuleViolation::ensure($items !== [] && count($items) <= self::MAX_LINES, 'La lista admite de 1 a '.self::MAX_LINES.' productos.');
        $lines = array_map(fn (array $item) => $this->line((int) $item['product_id'], $item['quantity']), array_values($items));

        return QuoteRequest::create(['name' => $name, 'phone' => $phone, 'note' => $note, 'items' => $lines, 'total' => $this->total($lines)]);
    }

    /**
     * Crea la cotización en borrador con los precios vigentes. Sin cliente, registra uno con el
     * nombre de la solicitud.
     */
    public function quote(int $id, ?int $customer, string $validUntil): int
    {
        return $this->operations->run('quote-request.quote', ['admin', 'cashier'], function () use ($id, $customer, $validUntil) {
            $request = $this->pending($id);
            $customer ??= $this->catalog->save(Customer::class, ['code' => 'WEB-'.$request->id, 'name' => $request->name, 'kind' => 'person', 'active' => true]);
            $quote = $this->quotes->draft($customer, $validUntil, array_map(
                fn (array $item) => Arr::only($item, ['product_id', 'quantity']), $request->items,
            ));
            $this->close($request, 'quoted', $quote);

            return $quote;
        });
    }

    public function dismiss(int $id): void
    {
        $this->operations->run('quote-request.dismiss', ['admin', 'cashier'], function () use ($id): void {
            $this->close($this->pending($id), 'dismissed');
        });
    }

    /**
     * Enlaces para entregar una cotización vigente: la página que se guarda como PDF y el
     * mensaje de WhatsApp ya escrito. El enlace está firmado porque muestra datos del cliente.
     *
     * @return array{pdf: string, whatsapp: string}|null
     */
    public function share(QuoteRequest $request): ?array
    {
        $quote = $request->quote;
        if (! $quote || ! in_array($quote->status, ['draft', 'accepted'], true) || ! $quote->valid_until->isFuture()) {
            return null;
        }
        $pdf = URL::temporarySignedRoute('store.quotation', $quote->valid_until->addDays(30), ['quote' => $quote->id]);
        $message = implode("\n", [
            "Hola, {$request->name}. Su cotización #{$quote->id} de FerreStock:",
            ...$quote->quoteLines->map(fn ($line) => '• '.(float) $line->quantity." {$line->product_name}: L {$line->subtotal}"),
            "Total: L {$quote->total}. Válida hasta el {$quote->valid_until->format('d/m/Y')}.",
            "Ver o guardar en PDF: $pdf",
            'Al venir a la tienda, dé su nombre.',
        ]);

        return ['pdf' => $pdf, 'whatsapp' => $this->whatsapp($request->phone, $message)];
    }

    /**
     * Productos de la solicitud que hoy no alcanzan.
     *
     * @return array<int, array{name: string, available: string}> por producto
     */
    public function shortages(QuoteRequest $request): array
    {
        $wanted = [];
        foreach ($request->items as $item) {
            $wanted[$item['product_id']] = [
                'name' => $item['name'],
                'quantity' => Decimal::add($wanted[$item['product_id']]['quantity'] ?? Decimal::ZERO, $item['quantity']),
            ];
        }
        $shortages = [];
        foreach ($wanted as $product => $line) {
            $available = Inventory::totalAvailable($product);
            if (! Decimal::atLeast($available, $line['quantity'])) {
                $shortages[$product] = ['name' => $line['name'], 'available' => $available];
            }
        }

        return $shortages;
    }

    /**
     * Mensaje para avisar que no se puede cotizar. No lleva cantidades: el público no las ve.
     *
     * @param  array<int, array{name: string, available: string}>  $shortages
     */
    public function outOfStockNotice(QuoteRequest $request, array $shortages): string
    {
        return $this->whatsapp($request->phone, implode("\n", [
            "Hola, {$request->name}. Le saluda FerreStock.",
            'Por el momento no podemos cotizar su solicitud:',
            ...array_map(fn (array $line) => "• {$line['name']}: ".(bccomp($line['available'], '0', 4) > 0 ? 'no tenemos la cantidad que pidió' : 'agotado'), array_values($shortages)),
            'Puede consultarnos en los próximos días.',
        ]));
    }

    private function whatsapp(string $phone, string $message): string
    {
        $phone = preg_replace('/\D+/', '', $phone);
        if (strlen($phone) === 8) {
            $phone = config('store.country_code').$phone;
        }

        return "https://wa.me/$phone?text=".rawurlencode($message);
    }

    /**
     * Cliente que probablemente envió la solicitud, para no registrarlo dos veces. Primero por el
     * teléfono de una solicitud ya cotizada y después por nombre, si solo hay uno igual. Es una
     * sugerencia: caja la confirma.
     *
     * @return array{id: int, name: string, match: 'phone'|'name'}|null
     */
    public function knownCustomer(QuoteRequest $request): ?array
    {
        // Los últimos 8 dígitos igualan el mismo número escrito con guiones, espacios o código de país.
        $local = fn (string $phone): string => substr(preg_replace('/\D+/', '', $phone), -8);
        $phone = $local($request->phone);

        $previous = QuoteRequest::with('quote.customer')->whereNotNull('quote_id')->whereKeyNot($request->id)
            ->where('phone', 'like', '%'.implode('%', str_split($phone)).'%')->latest('id')->get()
            ->first(fn (QuoteRequest $other): bool => $local($other->phone) === $phone && $other->quote->customer->active && ! $other->quote->customer->trashed());
        if ($previous) {
            return ['id' => $previous->quote->customer->id, 'name' => $previous->quote->customer->name, 'match' => 'phone'];
        }

        $named = Customer::where('active', true)->where('kind', '!=', 'counter')
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($request->name))])->limit(2)->get();

        return $named->count() === 1 ? ['id' => $named[0]->id, 'name' => $named[0]->name, 'match' => 'name'] : null;
    }

    private function pending(int $id): QuoteRequest
    {
        $request = QuoteRequest::lockForUpdate()->findOrFail($id);
        RuleViolation::ensure($request->status === 'pending', 'La solicitud ya fue atendida.');

        return $request;
    }

    private function close(QuoteRequest $request, string $status, ?int $quote = null): void
    {
        $before = $request->only(['status', 'quote_id']);
        $request->update(['status' => $status, 'quote_id' => $quote, 'handled_by' => $this->actor->user()->id, 'handled_at' => now()]);
        $this->actor->audit($request->getTable(), $request->id, $status, $before, $request->only(['status', 'quote_id']));
    }
}
