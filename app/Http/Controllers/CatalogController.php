<?php

namespace App\Http\Controllers;

use App\FerreStock\Actor;
use App\FerreStock\Catalog;
use App\FerreStock\LinePricing;
use App\FerreStock\Queries;
use App\FerreStock\RuleViolation;
use App\Http\Requests\SaveCatalogRequest;
use App\Http\Resources\CatalogResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductProvider;
use App\Models\Provider;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogController extends Controller
{
    public const MODULES = [
        'unidades' => [Unit::class, 'Unidades'],
        'categorias' => [Category::class, 'Categorías'],
        'marcas' => [Brand::class, 'Marcas'],
        'ubicaciones' => [Location::class, 'Ubicaciones'],
        'productos' => [Product::class, 'Productos'],
        'presentaciones' => [Presentation::class, 'Presentaciones'],
        'clientes' => [Customer::class, 'Clientes'],
        'proveedores' => [Provider::class, 'Proveedores'],
        'producto-proveedor' => [ProductProvider::class, 'Productos por proveedor'],
    ];

    public function __construct(private Catalog $service, private Actor $actor) {}

    public function scan(string $barcode, LinePricing $pricing): array
    {
        return ['data' => $this->mutate(fn () => $pricing->scan($barcode))];
    }

    public function index(Request $request, string $catalog, Queries $queries): mixed
    {
        [, $title] = self::MODULES[$catalog];
        $trash = $request->routeIs('*.trash');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:190'],
            'active' => ['nullable', 'boolean'],
            'kind' => ['nullable', Rule::in($catalog === 'clientes' ? array_keys(Customer::KINDS) : ['store', 'warehouse'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'provider_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $records = $queries->catalog($catalog, $filters['q'] ?? null,
            isset($filters['active']) ? $request->boolean('active') : null,
            (int) ($filters['page'] ?? 1), $trash, $filters['kind'] ?? null, $filters)->withQueryString();

        if ($request->is('api/*')) {
            return CatalogResource::collection($records);
        }

        $viewData = compact('catalog', 'title', 'trash', 'filters', 'records');
        if ($request->ajax()) {
            return view('catalogs._list', $viewData);
        }

        $options = match ($catalog) {
            'productos' => [
                'categories' => Category::withTrashed()->orderBy('name')->pluck('name', 'id')->all(),
                'brands' => Brand::withTrashed()->orderBy('name')->pluck('name', 'id')->all(),
            ],
            'producto-proveedor', 'presentaciones' => [
                'providers' => $catalog === 'producto-proveedor' ? Provider::withTrashed()->orderBy('name')->pluck('name', 'id')->all() : [],
                'products' => Product::withTrashed()->orderBy('sku')->get(['id', 'sku', 'name'])
                    ->mapWithKeys(fn (Product $product) => [$product->id => $product->sku.' · '.$product->name])->all(),
            ],
            default => [],
        };

        return view('catalogs.index', $viewData + $options);
    }

    public function show(Request $request, string $catalog, int $id): mixed
    {
        [$model] = self::MODULES[$catalog];
        $roles = match ($model) {
            Customer::class => ['admin', 'cashier'],
            Provider::class, ProductProvider::class => ['admin'],
            default => ['admin', 'cashier', 'warehouse'],
        };
        $this->actor->authorize($roles, $model === Location::class ? $id : null);

        return new CatalogResource($model::findOrFail($id));
    }

    public function form(Request $request, string $catalog, ?int $id = null): mixed
    {
        [$model, $title] = self::MODULES[$catalog];
        $record = $id === null ? new $model : $model::findOrFail($id);
        $assignments = $record instanceof Location && $record->exists
            ? $record->locationUsers()->with('user')->paginate(25)
            : null;
        $staff = $assignments !== null && $record->active
            ? User::whereIn('role', ['warehouse', 'display'])->where('active', true)
                ->whereNotIn('id', $record->locationUsers()->select('user_id'))->orderBy('name')->pluck('name', 'id')->all()
            : [];

        $options = match ($catalog) {
            'productos' => [
                'units' => $record->exists ? [] : Unit::where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
                'categories' => Category::where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
                'brands' => Brand::where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
            ],
            'producto-proveedor', 'presentaciones' => [
                'providers' => $catalog === 'producto-proveedor' && ! $record->exists
                    ? Provider::where('active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
                'selectedProvider' => $request->integer('provider_id'),
                'products' => $record->exists ? [] : Product::where('active', true)->orderBy('sku')->get(['id', 'sku', 'name'])
                    ->mapWithKeys(fn (Product $product) => [$product->id => $product->sku.' · '.$product->name])->all(),
                'selectedProduct' => $request->integer('product_id'),
            ],
            default => [],
        };

        return view('catalogs.form', compact('catalog', 'title', 'record', 'assignments', 'staff') + $options);
    }

    public function save(SaveCatalogRequest $request, string $catalog, ?int $id = null): mixed
    {
        [$model] = self::MODULES[$catalog];
        $fields = $request->validated();
        foreach (['active', 'fractional'] as $field) {
            if (array_key_exists($field, $fields)) {
                $fields[$field] = $request->boolean($field);
            }
        }

        $saved = $this->mutate(fn () => $this->service->save($model, $fields, $id));

        if ($request->is('api/*') || ($catalog === 'clientes' && $id === null && $request->expectsJson())) {
            return (new CatalogResource($model::findOrFail($saved)))->response()->setStatusCode($id === null ? 201 : 200);
        }

        // Quien solo puede crear (caja con clientes) vuelve al listado; no tiene pantalla de edición.
        return $request->user()->can('manage-catalogs')
            ? to_route('catalogs.edit', [$catalog, $saved])->with('status', 'Registro guardado.')
            : to_route('catalogs.index', $catalog)->with('status', 'Registro guardado.');
    }

    public function destroy(Request $request, string $catalog, int $id): mixed
    {
        [$model] = self::MODULES[$catalog];
        $this->mutate(fn () => $this->service->trash($model, $id));

        return $request->is('api/*') ? response()->noContent()
            : to_route('catalogs.index', $catalog)->with('status', $request->user()->can('view-trash')
                ? 'Registro enviado a la papelera.' : 'Registro eliminado.');
    }

    public function restore(Request $request, string $catalog, int $id): mixed
    {
        [$model] = self::MODULES[$catalog];
        $this->mutate(fn () => $this->service->restore($model, $id));

        return $request->is('api/*') ? new CatalogResource($model::findOrFail($id))
            : to_route('catalogs.trash', $catalog)->with('status', 'Registro restaurado.');
    }

    public function assignments(Request $request, string $catalog, int $id): mixed
    {
        abort_unless($catalog === 'ubicaciones', 404);
        $location = Location::findOrFail($id);

        return CatalogResource::collection($location->locationUsers()->paginate(25));
    }

    public function assign(Request $request, string $catalog, int $id): mixed
    {
        abort_unless($catalog === 'ubicaciones', 404);
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1']]);
        $assignment = $this->mutate(fn () => $this->service->assignLocation($id, (int) $data['user_id']));

        return $request->is('api/*') ? new CatalogResource(LocationUser::findOrFail($assignment))
            : to_route('catalogs.edit', [$catalog, $id])->with('status', 'Personal asignado.');
    }

    public function revoke(Request $request, string $catalog, int $id, int $assignment): mixed
    {
        abort_unless($catalog === 'ubicaciones', 404);
        $link = Location::findOrFail($id)->locationUsers()->findOrFail($assignment);
        $this->mutate(fn () => $this->service->trash(LocationUser::class, $link->id));

        return $request->is('api/*') ? response()->noContent()
            : to_route('catalogs.edit', [$catalog, $id])->with('status', 'Asignación retirada.');
    }

    private function mutate(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (RuleViolation $exception) {
            throw ValidationException::withMessages(['catalog' => $exception->getMessage()]);
        }
    }
}
