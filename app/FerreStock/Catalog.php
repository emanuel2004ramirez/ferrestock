<?php

namespace App\FerreStock;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Location;
use App\Models\LocationUser;
use App\Models\ModelBase;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\ProductProvider;
use App\Models\Provider;
use App\Models\Stock;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class Catalog
{
    private const FIELDS = [
        Brand::class => ['code', 'name', 'active'],
        Category::class => ['code', 'name', 'active'],
        Customer::class => ['code', 'name', 'kind', 'tax_id', 'email', 'active'],
        Location::class => ['code', 'name', 'kind', 'address', 'active'],
        LocationUser::class => ['location_id', 'user_id'],
        Presentation::class => ['product_id', 'code', 'name', 'factor', 'fractional', 'active'],
        Product::class => ['sku', 'name', 'description', 'unit_id', 'category_id', 'brand_id', 'price', 'active'],
        ProductProvider::class => ['product_id', 'provider_id', 'supplier_sku'],
        Provider::class => ['code', 'name', 'tax_id', 'email', 'active'],
        Unit::class => ['code', 'name', 'fractional', 'active'],
    ];

    public function __construct(private Operation $operations) {}

    public static function active(string $model, int $id): ModelBase
    {
        $record = $model::find($id);
        RuleViolation::ensure($record && ($record->active ?? true), 'El registro solicitado está inactivo o no existe.');

        return $record;
    }

    public static function reason(string $reason): string
    {
        $reason = trim($reason);
        RuleViolation::ensure($reason !== '' && mb_strlen($reason) <= 190, 'Indica un motivo de 1 a 190 caracteres.');

        return $reason;
    }

    public function save(string $model, array $fields, ?int $id = null): int
    {
        $roles = $model === Customer::class && $id === null ? ['admin', 'cashier'] : ['admin'];

        return $this->operations->run('catalog.save', $roles, function () use ($model, $fields, $id) {
            RuleViolation::ensure(isset(self::FIELDS[$model]), 'Catálogo desconocido.');
            $record = $id === null ? new $model : $model::lockForUpdate()->findOrFail($id);
            foreach (['active', 'fractional'] as $flag) {
                if (array_key_exists($flag, $fields)) {
                    RuleViolation::ensure(in_array($fields[$flag], [true, false, 0, 1], true), 'Indica un valor booleano para '.$flag.'.');
                }
            }
            $record->fill(array_intersect_key($fields, array_flip(self::FIELDS[$model])));
            foreach (['code', 'sku', 'name'] as $field) {
                if (in_array($field, self::FIELDS[$model], true)) {
                    RuleViolation::ensure(is_string($record->$field), 'Indica el campo '.$field.'.');
                    $record->$field = self::reason($record->$field);
                    if ($field !== 'name') {
                        RuleViolation::ensure(! $record->exists || ! $record->isDirty($field), 'El código o SKU es permanente.');
                        if (! $record->exists) {
                            $used = $model::withTrashed()->where($field, $record->$field);
                            if ($record instanceof Presentation) {
                                $used->where('product_id', $record->product_id);
                            }
                            RuleViolation::ensure(! $used->exists(), 'El código o SKU ya existe. Revisa también la papelera.');
                        }
                    }
                }
            }
            if ($record instanceof Location || $record instanceof Customer) {
                $kinds = $record instanceof Location ? ['store', 'warehouse'] : array_keys(Customer::KINDS);
                RuleViolation::ensure(in_array($record->kind, $kinds, true), 'Tipo de catálogo inválido.');
            }
            if ($record instanceof Location && $record->exists) {
                RuleViolation::ensure(! $record->isDirty('kind'), 'El tipo de una ubicación existente es permanente.');
            }
            if ($model === Product::class) {
                if (array_key_exists('image', $fields)) {
                    ProductImage::replace($record, $fields['image']);
                }
                $record->price = Decimal::money($fields['price'] ?? $record->price);
                RuleViolation::ensure(! $record->exists || ! $record->isDirty('unit_id'), 'La unidad base de un producto existente es permanente.');
            }
            if ($model === Presentation::class) {
                if (array_key_exists('barcode', $fields)) {
                    Barcode::assign($record, $fields['barcode']);
                }
                $record->factor = Decimal::quantity($fields['factor'] ?? $record->factor);
                RuleViolation::ensure(! $record->exists || ! $record->isDirty('product_id'), 'Una presentación pertenece a un solo producto.');
            }
            if ($model === Unit::class) {
                RuleViolation::ensure(! $record->exists || ! $record->isDirty('fractional'), 'La divisibilidad de una unidad existente es permanente.');
            }
            if ($record->exists && ($record instanceof ProductProvider || $record instanceof LocationUser)) {
                $links = $record instanceof ProductProvider ? ['product_id', 'provider_id'] : ['location_id', 'user_id'];
                RuleViolation::ensure(! $record->isDirty($links), 'Restaura o crea una asociación independiente para cambiar sus integrantes.');
            }
            $this->dependencies($record);
            if ($record instanceof ProductProvider && ! $record->exists) {
                $duplicate = ProductProvider::withTrashed()
                    ->where('product_id', $record->product_id)
                    ->where('provider_id', $record->provider_id)
                    ->exists();
                RuleViolation::ensure(! $duplicate, 'El producto ya está asociado a este proveedor. Revisa también la papelera.');
            }
            $record->save();

            return $record->id;
        });
    }

    public function assignLocation(int $location, int $user): int
    {
        return $this->operations->run('catalog.location.assign', ['admin'], function () use ($location, $user) {
            $fields = ['location_id' => $location, 'user_id' => $user];
            $assignment = LocationUser::withTrashed()->where($fields)->lockForUpdate()->first()
                ?? new LocationUser($fields);
            $this->dependencies($assignment);

            if ($assignment->trashed()) {
                $assignment->restore();
            } elseif (! $assignment->exists) {
                $assignment->save();
            }

            return $assignment->id;
        });
    }

    public function trash(string $model, int $id): void
    {
        $this->operations->run('catalog.trash', ['admin'], function () use ($model, $id) {
            RuleViolation::ensure(isset(self::FIELDS[$model]), 'Catálogo desconocido.');
            $record = $model::lockForUpdate()->findOrFail($id);
            $this->checkCommitments($record);
            $record->delete();
        });
    }

    public function restore(string $model, int $id): void
    {
        $this->operations->run('catalog.restore', ['admin'], function () use ($model, $id) {
            RuleViolation::ensure(isset(self::FIELDS[$model]), 'Catálogo desconocido.');
            $record = $model::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $this->dependencies($record);
            $record->restore();
        });
    }

    public function trashPage(string $model, int $page = 1): LengthAwarePaginator
    {
        app(Actor::class)->authorize(['admin']);
        RuleViolation::ensure(isset(self::FIELDS[$model]), 'Catálogo desconocido.');

        return $model::onlyTrashed()->orderBy('id')->paginate(25, ['*'], 'page', $page);
    }

    private function checkCommitments(ModelBase $record): void
    {
        if ($record instanceof Product || $record instanceof Location) {
            $column = $record instanceof Product ? 'product_id' : 'location_id';
            RuleViolation::ensure(! Stock::where($column, $record->id)->where('reserved', '>', 0)->exists(), 'El registro tiene reservas vigentes.');
        }
        if ($record instanceof Unit) {
            RuleViolation::ensure(! Product::where('unit_id', $record->id)->where('active', true)->exists(), 'La unidad pertenece a productos activos.');
        }
        if ($record instanceof Location) {
            $open = Transfer::whereIn('status', ['requested', 'preparing', 'dispatched', 'partial'])
                ->where(fn ($query) => $query->where('origin_id', $record->id)->orWhere('destination_id', $record->id));
            RuleViolation::ensure(! $open->exists(), 'La ubicación tiene traslados en curso.');
        }
    }

    private function dependencies(ModelBase $record): void
    {
        $targets = ['product_id' => Product::class, 'location_id' => Location::class, 'provider_id' => Provider::class,
            'category_id' => Category::class, 'brand_id' => Brand::class, 'unit_id' => Unit::class];
        foreach ($targets as $field => $class) {
            if ($record->$field !== null) {
                self::active($class, (int) $record->$field);
            }
        }
        if ($record instanceof ProductProvider) {
            RuleViolation::ensure($record->product_id !== null && $record->provider_id !== null, 'Selecciona un producto y un proveedor.');
        }
        if ($record instanceof LocationUser) {
            RuleViolation::ensure(User::whereKey($record->user_id)->whereIn('role', ['warehouse', 'display'])->where('active', true)->exists(), 'El usuario no es personal activo de bodega ni una pantalla de entregas.');
        }
        if ($record instanceof Product || $record instanceof Presentation) {
            RuleViolation::ensure(($record instanceof Product ? $record->unit_id : $record->product_id) !== null, 'Falta la dependencia obligatoria del catálogo.');
        }
        if ($record->exists && $record->isDirty('active') && ! $record->active) {
            $this->checkCommitments($record);
        }
    }
}
