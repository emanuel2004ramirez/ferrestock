<?php

namespace App\Http\Controllers;

use App\FerreStock\RuleViolation;
use App\FerreStock\Storefront;
use App\Http\Requests\StoreRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\Quote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Catálogo público. La lista de cotización vive en la sesión del visitante.
 */
class StoreController extends Controller
{
    private const LIST = 'quote_list';

    public function __construct(private Storefront $store) {}

    public function catalog(StoreRequest $request): View|JsonResponse
    {
        $products = $this->store->products(
            $request->validated('q'), $request->integer('category') ?: null, $request->integer('brand') ?: null, $request->integer('page', 1),
        )->withQueryString();

        if ($request->is('api/*')) {
            return response()->json($products->through(fn (Product $product): array => [
                'id' => $product->id, 'sku' => $product->sku, 'name' => $product->name, 'description' => $product->description,
                'category' => $product->category?->name, 'brand' => $product->brand?->name, 'unit' => $product->unit->name,
                'price' => $product->price, 'image_url' => $product->imageUrl(), 'availability' => $this->store->availability($product),
            ]));
        }

        $data = ['products' => $products, 'store' => $this->store];
        if ($request->ajax()) {
            return view('store.products', $data);
        }

        return view('store.catalog', $data + [
            'categories' => Category::where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'brands' => Brand::where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'locations' => Location::where('active', true)->where('kind', 'store')->orderBy('name')->get(['name', 'address']),
        ]);
    }

    public function list(Request $request): View
    {
        $lines = [];
        $missing = false;
        $list = $request->session()->get(self::LIST, []);
        foreach ($list as $product => $quantity) {
            try {
                $lines[] = $this->store->line($product, $quantity);
            } catch (RuleViolation) {
                // El producto se retiró del catálogo después de agregarlo.
                unset($list[$product]);
                $missing = true;
            }
        }
        $request->session()->put(self::LIST, $list);

        return view('store.list', ['lines' => $lines, 'total' => $this->store->total($lines), 'missing' => $missing]);
    }

    public function add(StoreRequest $request): RedirectResponse
    {
        $list = $request->session()->get(self::LIST, []);
        $product = $request->integer('product_id');
        RuleViolation::ensure(isset($list[$product]) || count($list) < Storefront::MAX_LINES, 'La lista admite hasta '.Storefront::MAX_LINES.' productos.');
        $line = $this->store->line($product, $request->validated('quantity'));
        $list[$product] = isset($list[$product])
            ? $this->store->line($product, bcadd($list[$product], $line['quantity'], 4))['quantity']
            : $line['quantity'];
        $request->session()->put(self::LIST, $list);

        return back()->with('status', "Agregado a su lista: {$line['name']}.");
    }

    public function update(StoreRequest $request): RedirectResponse
    {
        $list = $request->session()->get(self::LIST, []);
        foreach ($request->validated('quantities') as $product => $quantity) {
            if (isset($list[$product])) {
                $list[$product] = $this->store->line($product, $quantity)['quantity'];
            }
        }
        $request->session()->put(self::LIST, $list);

        return to_route('store.list')->with('status', 'Cantidades actualizadas.');
    }

    public function remove(Request $request, int $product): RedirectResponse
    {
        $request->session()->forget(self::LIST.'.'.$product);

        return to_route('store.list')->with('status', 'Producto quitado de la lista.');
    }

    public function submit(StoreRequest $request): JsonResponse|RedirectResponse
    {
        if ($request->is('api/*')) {
            $created = $this->store->request($request->validated('name'), $request->validated('phone'), $request->validated('note'), $request->validated('items'));

            return response()->json(['data' => ['number' => $created->id, 'total' => $created->total]], 201);
        }

        $items = [];
        foreach ($request->session()->get(self::LIST, []) as $product => $quantity) {
            $items[] = ['product_id' => $product, 'quantity' => $quantity];
        }
        $created = $this->store->request($request->validated('name'), $request->validated('phone'), $request->validated('note'), $items);
        $request->session()->forget(self::LIST);

        return to_route('store.sent')->with('sent', ['number' => $created->id, 'total' => $created->total]);
    }

    /**
     * Cotización que el cliente abre desde el enlace firmado que recibe.
     */
    public function quotation(int $quote): View
    {
        return view('store.quotation', [
            'quote' => Quote::with(['customer', 'quoteLines'])->findOrFail($quote),
            'locations' => Location::where('active', true)->where('kind', 'store')->orderBy('name')->get(['name', 'address']),
        ]);
    }

    public function sent(Request $request): View|RedirectResponse
    {
        $sent = $request->session()->get('sent');

        return $sent ? view('store.sent', compact('sent')) : to_route('store.catalog');
    }
}
