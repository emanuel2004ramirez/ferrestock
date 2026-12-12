<?php

namespace App\FerreStock;

use App\Models\Customer;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Sale;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class DraftLifecycle
{
    private const DOCUMENTS = [
        Sale::class => ['saleLines', ['admin', 'cashier']],
        Quote::class => ['quoteLines', ['admin', 'cashier']],
        Purchase::class => ['purchaseLines', ['admin']],
    ];

    public function __construct(private Operation $operations, private Actor $actor) {}

    public function trash(string $model, int $id): void
    {
        [, $roles] = $this->document($model);
        $this->operations->run('draft.trash', $roles, fn () => $model::lockForUpdate()->findOrFail($id)->delete());
    }

    public function restore(string $model, int $id): void
    {
        [$relation, $roles] = $this->document($model);
        $this->operations->run('draft.restore', $roles, function () use ($model, $id, $relation) {
            $record = $model::onlyTrashed()->lockForUpdate()->findOrFail($id);
            RuleViolation::ensure($record->status === 'draft', 'Solo se pueden restaurar borradores.');
            if ($record instanceof Purchase) {
                Catalog::active(Provider::class, $record->provider_id);
            } else {
                Catalog::active(Customer::class, $record->customer_id);
            }
            foreach ($record->$relation as $line) {
                Catalog::active(Product::class, $line->product_id);
                if ($line->presentation_id !== null) {
                    Catalog::active(Presentation::class, $line->presentation_id);
                }
            }
            $record->restore();
        });
    }

    public function trashPage(string $model, int $page = 1): LengthAwarePaginator
    {
        [, $roles] = $this->document($model);
        $this->actor->authorize($roles);

        return $model::onlyTrashed()->orderBy('id')->paginate(25, ['*'], 'page', $page);
    }

    private function document(string $model): array
    {
        RuleViolation::ensure(isset(self::DOCUMENTS[$model]), 'Tipo de documento inválido.');

        return self::DOCUMENTS[$model];
    }
}
